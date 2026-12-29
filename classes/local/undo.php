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
 * Undoes a run: sets the permissions it changed back to their old values.
 *
 * Only the permissions the run actually changed are set back, with the old
 * value logged by the run ({@see change}). Each of them is checked first:
 * - conflict: the permission has another value than the one the run set,
 *   because it was changed since, by hand or by a later run. It is skipped,
 *   so the later change stays.
 * - missing: the course category, course or role no longer exists. It is
 *   skipped as well.
 *
 * Undoing is a run of its own with the origin "undo", which refers to the
 * undone run. It runs under the same lock as the job and in one transaction,
 * like a normal run ({@see executor}). Any run of a job can be undone, also
 * an older one; the check for conflicts protects later changes.
 *
 * A run cannot be undone if:
 * - its job is archived or no longer exists,
 * - it was not successful, or it changed nothing,
 * - it is an undo itself (to repeat the changes, run the job again),
 * - it was undone already,
 * - its single changes were deleted at the end of the retention period.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class undo {
    /** @var int The permission is set back to its old value. */
    const ITEM_OK = 0;

    /** @var int The permission was changed since the run; it is skipped. */
    const ITEM_CONFLICT = 1;

    /** @var int The course category, course or role no longer exists; it is skipped. */
    const ITEM_MISSING = 2;

    // ----------------------------------------------------------------------------------------------------------------
    // Checks.

    /**
     * Check whether a run can be undone.
     *
     * @param run $run The run.
     * @return string|null Why the run cannot be undone, or null if it can.
     */
    public static function check(run $run): ?string {
        $job = job::get_record(['id' => $run->get('jobid')]);
        if (!$job || $job->get('archived')) {
            $key = 'undo_blocked_archived';
        } else if ((int) $run->get('origin') === run::ORIGIN_UNDO) {
            $key = 'undo_blocked_undo';
        } else if ((int) $run->get('status') !== run::STATUS_SUCCESS) {
            $key = 'undo_blocked_status';
        } else if ($run->get('detailspurged')) {
            $key = 'undo_blocked_purged';
        } else if (self::get_undo_run($run)) {
            $key = 'undo_blocked_done';
        } else if (!$run->get('countchanged')) {
            $key = 'undo_blocked_nochanges';
        } else {
            return null;
        }
        return get_string($key, 'tool_capscheduler');
    }

    /**
     * Get the successful run that undid a run.
     *
     * @param run $run The run.
     * @return run|null The undo run, or null if the run was not undone.
     */
    public static function get_undo_run(run $run): ?run {
        $runs = run::get_records(['revertofrunid' => $run->get('id'), 'status' => run::STATUS_SUCCESS], 'id', 'DESC', 0, 1);
        return $runs ? reset($runs) : null;
    }

    /**
     * Get the permissions the run changed, each with what undoing does with it.
     *
     * Each item has the properties of the change ({@see change::get_for_run()})
     * and in addition:
     * - context: the context of the target, null if it no longer exists,
     * - current: the current permission (0 = not set),
     * - status: one of the ITEM_* constants,
     * - message: why the permission is skipped, null for ITEM_OK.
     *
     * @param run $run The run.
     * @return stdClass[] Items in the order the run made the changes.
     */
    public static function get_items(run $run): array {
        global $DB;

        $roles = array_flip($DB->get_fieldset_select('role', 'id', ''));
        $items = [];
        foreach (change::get_for_run($run->get('id')) as $item) {
            if ((int) $item->result !== change::RESULT_CHANGED) {
                continue;
            }
            $item->context = context::instance_by_id($item->contextid, IGNORE_MISSING) ?: null;
            $item->current = (int) $DB->get_field('role_capabilities', 'permission', [
                'contextid' => $item->contextid,
                'roleid' => $item->roleid,
                'capability' => $item->capability,
            ]);
            $item->status = self::ITEM_OK;
            $item->message = null;
            if (!$item->context) {
                $item->status = self::ITEM_MISSING;
                $item->message = get_string('precheck_contextmissing', 'tool_capscheduler');
            } else if (!isset($roles[$item->roleid])) {
                $item->status = self::ITEM_MISSING;
                $item->message = get_string('precheck_rolemissing', 'tool_capscheduler');
            } else if ($item->current !== (int) $item->newpermission) {
                $item->status = self::ITEM_CONFLICT;
                $item->message = get_string('undo_conflict', 'tool_capscheduler');
            }
            $items[] = $item;
        }
        return $items;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Undo.

    /**
     * Undo a run.
     *
     * @param run $run The run to undo.
     * @return run The finished undo run.
     * @throws \moodle_exception If the run cannot be undone or its job runs right now.
     */
    public static function execute(run $run): run {
        $reason = self::check($run);
        if ($reason !== null) {
            throw new \moodle_exception('undo_blocked', 'tool_capscheduler', '', $reason);
        }
        $job = new job($run->get('jobid'));
        $lock = \core\lock\lock_config::get_lock_factory('tool_capscheduler')->get_lock('job_' . $job->get('id'), 0);
        if (!$lock) {
            throw new \moodle_exception('error_runlocked', 'tool_capscheduler');
        }

        try {
            $undorun = run::start($job, run::ORIGIN_UNDO, null, $run->get('id'));
            $error = self::apply($run, $undorun);
            $undorun->finish($error === null ? run::STATUS_SUCCESS : run::STATUS_FAILED, $error);
            return $undorun;
        } finally {
            $lock->release();
        }
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Set the permissions back and log the changes, in one transaction.
     *
     * The changes of the undo run are logged the other way round: the old
     * value is the value the undone run set, the new value the one it replaced.
     *
     * @param run $run The run to undo.
     * @param run $undorun The running undo run.
     * @return string|null The error message if the changes were rolled back, null on success.
     */
    private static function apply(run $run, run $undorun): ?string {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $changes = [];
            foreach (self::get_items($run) as $item) {
                $change = (object) [
                    'contextid' => (int) $item->contextid,
                    'roleid' => (int) $item->roleid,
                    'capability' => $item->capability,
                    'oldpermission' => $item->current,
                    'newpermission' => (int) $item->oldpermission,
                    'result' => change::RESULT_SKIPPED,
                    'message' => $item->message,
                ];
                if ($item->status === self::ITEM_OK) {
                    executor::set_permission($item->capability, $change->newpermission, $change->roleid, $change->contextid);
                    $change->result = change::RESULT_CHANGED;
                }
                $changes[] = $change;
            }
            $counts = change::add($undorun->get('id'), $changes);
            $transaction->allow_commit();
            // Only after the commit: the numbers are saved with the end of the run.
            $undorun->set_counts($counts);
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
}
