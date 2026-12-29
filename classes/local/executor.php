<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_capscheduler\local;

use context;
use stdClass;

/**
 * Carries out a job: sets the permissions of its rules on its targets.
 *
 * A run goes like this:
 * 1. A lock makes sure that a job never runs twice at the same time, e.g. by
 *    the schedule and by hand.
 * 2. The run is saved with the status "running" ({@see run::start()}).
 * 3. The precheck runs. If it finds errors, the run ends as "aborted" and
 *    nothing is changed.
 * 4. Every rule is set on every target as override, in one transaction; the
 *    targets include what the patterns of the job find at this moment
 *    ({@see target::get_for_job()}). "Inherit" removes the override, every other permission is set exactly,
 *    also if it equals the inherited one. Permissions that have the new value
 *    already are left as they are. Every change is logged with the old and
 *    the new value ({@see change}).
 * 5. If anything fails, all changes are rolled back and the run ends as
 *    "failed" with the error message. Otherwise it ends as "successful".
 * 6. After a successful run, the reverse job is created if the job asks for
 *    it ({@see reverse::create_if_requested()}).
 *
 * A reverse job sets the permission of every entry instead (step 4), but only
 * if the context still has the permission the original set; otherwise the
 * entry is skipped with a note ({@see self::apply_reverse()}).
 *
 * The job may be inactive (manual run); archived jobs cannot run.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class executor {
    // ----------------------------------------------------------------------------------------------------------------
    // Run.

    /**
     * Run a job.
     *
     * @param job $job The job.
     * @param int $origin One of the run::ORIGIN_* constants.
     * @param int|null $timescheduled Planned run time of a scheduled run, null for others.
     * @return run The finished run.
     * @throws \moodle_exception If the job is archived or runs already.
     */
    public static function run(job $job, int $origin, ?int $timescheduled = null): run {
        if ($job->get('archived')) {
            throw new \moodle_exception('error_jobarchived', 'tool_capscheduler');
        }
        $lock = \core\lock\lock_config::get_lock_factory('tool_capscheduler')->get_lock('job_' . $job->get('id'), 0);
        if (!$lock) {
            throw new \moodle_exception('error_runlocked', 'tool_capscheduler');
        }

        try {
            $run = run::start($job, $origin, $timescheduled);

            $precheck = new precheck($job);
            if ($precheck->has_errors()) {
                $errors = count($precheck->get_job_errors()) + $precheck->get_counts()[precheck::STATUS_ERROR];
                $run->finish(run::STATUS_ABORTED, get_string('run_message_aborted', 'tool_capscheduler', $errors));
                return $run;
            }

            $error = self::apply($job, $run);
            if ($error !== null) {
                $run->finish(run::STATUS_FAILED, $error);
                return $run;
            }

            self::set_lastrun($job, $run->get('timestarted'));
            $run->finish(run::STATUS_SUCCESS);

            // A problem with the reverse job must not hide the successful run.
            try {
                reverse::create_if_requested($job, $run);
            } catch (\Throwable $exception) {
                debugging('Reverse job for run ' . $run->get('id') . ' could not be created: ' . $exception->getMessage());
            }
            return $run;
        } finally {
            $lock->release();
        }
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Set the permissions of all rules on all targets and log the changes, in one transaction.
     *
     * @param job $job The job.
     * @param run $run The running run.
     * @return string|null The error message if the changes were rolled back, null on success.
     */
    private static function apply(job $job, run $run): ?string {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $changes = [];
            if ($job->is_reverse()) {
                foreach (reverse::get_records(['jobid' => $job->get('id')], 'id') as $entry) {
                    $changes[] = self::apply_reverse($entry);
                }
            } else {
                $rules = rule::get_records(['jobid' => $job->get('id')], 'id');
                // Targets of the job and those its patterns find now, see target::get_for_job().
                foreach (target::get_for_job($job->get('id')) as $target) {
                    $context = $target->get_context();
                    foreach ($rules as $rule) {
                        $changes[] = self::apply_rule($rule, $context, (int) $target->get('contextid'));
                    }
                }
            }
            $counts = change::add($run->get('id'), $changes);
            $transaction->allow_commit();
            // Only after the commit: the numbers are saved with the end of the run.
            $run->set_counts($counts);
            return null;
        } catch (\Throwable $exception) {
            try {
                $transaction->rollback($exception);
            } catch (\Throwable $rethrown) {
                // The rollback throws the exception again; it is reported by the message of the run.
                unset($rethrown);
            }
            return $exception->getMessage();
        }
    }

    /**
     * Set the permission of a rule on a target.
     *
     * @param rule $rule The rule.
     * @param context|null $context Context of the target, null if it no longer exists.
     * @param int $contextid ID of the context, also if it no longer exists.
     * @return stdClass The change for the log, see {@see change::add()}.
     */
    private static function apply_rule(rule $rule, ?context $context, int $contextid): stdClass {
        global $DB;

        $change = (object) [
            'contextid' => $contextid,
            'roleid' => (int) $rule->get('roleid'),
            'capability' => $rule->get('capability'),
            'oldpermission' => CAP_INHERIT,
            'newpermission' => (int) $rule->get('permission'),
            'result' => change::RESULT_SKIPPED,
        ];
        if (!$context) {
            // The course category or course was deleted in Moodle; its overrides are gone with it.
            $change->message = get_string('precheck_contextmissing', 'tool_capscheduler');
            return $change;
        }

        $change->oldpermission = (int) $DB->get_field('role_capabilities', 'permission', [
            'contextid' => $contextid,
            'roleid' => $change->roleid,
            'capability' => $change->capability,
        ]);
        if ($change->oldpermission === $change->newpermission) {
            $change->result = change::RESULT_UNCHANGED;
            return $change;
        }

        self::set_permission($change->capability, $change->newpermission, $change->roleid, $contextid);
        $change->result = change::RESULT_CHANGED;
        return $change;
    }

    /**
     * Restore the permission of an entry of a reverse job, and describe the change for the log.
     *
     * The entry is only restored if the context still has the permission the
     * original set. If it was changed in the meantime, e.g. by hand, it is
     * skipped with a note, so the change made in the meantime is kept.
     *
     * @param reverse $entry The entry.
     * @return stdClass The change, as expected by {@see change::add()}.
     */
    private static function apply_reverse(reverse $entry): stdClass {
        global $DB;

        $change = (object) [
            'contextid' => (int) $entry->get('contextid'),
            'roleid' => (int) $entry->get('roleid'),
            'capability' => $entry->get('capability'),
            'oldpermission' => CAP_INHERIT,
            'newpermission' => (int) $entry->get('permission'),
            'result' => change::RESULT_SKIPPED,
        ];
        if (!$entry->get_context()) {
            // The course category or course was deleted in Moodle; its overrides are gone with it.
            $change->message = get_string('precheck_contextmissing', 'tool_capscheduler');
            return $change;
        }

        $change->oldpermission = (int) $DB->get_field('role_capabilities', 'permission', [
            'contextid' => $change->contextid,
            'roleid' => $change->roleid,
            'capability' => $change->capability,
        ]);
        if ($change->oldpermission === $change->newpermission) {
            $change->result = change::RESULT_UNCHANGED;
            return $change;
        }
        if ($change->oldpermission !== (int) $entry->get('expected')) {
            $permissions = rule::get_permission_names();
            $change->message = get_string('run_reverseconflict', 'tool_capscheduler', (object) [
                'current' => $permissions[$change->oldpermission] ?? $change->oldpermission,
                'expected' => $permissions[(int) $entry->get('expected')] ?? $entry->get('expected'),
            ]);
            return $change;
        }

        self::set_permission($change->capability, $change->newpermission, $change->roleid, $change->contextid);
        $change->result = change::RESULT_CHANGED;
        return $change;
    }

    /**
     * Set a permission as override in a context, or remove the override.
     *
     * The override is set exactly. role_change_permission() would leave out an
     * override that equals the inherited permission, so a rule like "allow"
     * would not protect against later changes above. Also used to undo runs
     * ({@see undo}).
     *
     * @param string $capability The capability.
     * @param int $permission The permission (CAP_* value); CAP_INHERIT removes the override.
     * @param int $roleid ID of the role.
     * @param int $contextid ID of the context.
     */
    public static function set_permission(string $capability, int $permission, int $roleid, int $contextid): void {
        if ($permission === CAP_INHERIT) {
            unassign_capability($capability, $roleid, $contextid);
        } else {
            assign_capability($capability, $permission, $roleid, $contextid, true);
        }
    }

    /**
     * Remember the time of the last run in the job.
     *
     * Set directly in the database: the last run is a runtime field and must
     * not deactivate the job.
     *
     * @param job $job The job.
     * @param int $time Start time of the run.
     */
    private static function set_lastrun(job $job, int $time): void {
        global $DB;
        $DB->set_field(job::TABLE, 'lastrun', $time, ['id' => $job->get('id')]);
    }
}
