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

use html_writer;
use stdClass;

/**
 * Actions on several jobs at once, chosen in the sticky footer of the job list.
 *
 * Every action is checked per job first ({@see self::check()}). Jobs for
 * which the action is not possible are skipped with a reason, the others are
 * processed ({@see self::execute()}). The confirmation page bulk.php shows the
 * result of the check before anything changes.
 *
 * Users who can only view the jobs ({@see access}) only get the export.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk {
    /** @var string[] Actions of the tab "Jobs", in the order of the select. */
    public const JOB_ACTIONS = ['activate', 'deactivate', 'move', 'run', 'export', 'archive'];

    /** @var string[] Actions of the tab "Archive", in the order of the select. */
    public const ARCHIVE_ACTIONS = ['export', 'restore', 'delete'];

    /** @var string[] Actions for users who can only view the jobs, in both tabs. */
    public const VIEW_ACTIONS = ['export'];

    /** @var string[] String keys of the names of the actions. */
    private const LABELS = [
        'activate' => 'job_activate',
        'deactivate' => 'job_deactivate',
        'move' => 'job_move',
        'run' => 'job_run',
        'export' => 'job_export',
        'archive' => 'job_archive',
        'restore' => 'job_restore',
        'delete' => 'job_delete',
    ];

    // ----------------------------------------------------------------------------------------------------------------
    // Actions.

    /**
     * Get the actions of a tab with their names, for the current user.
     *
     * @param bool $archive True for the tab "Archive".
     * @return string[] Names of the actions, keyed by action.
     */
    public static function get_actions(bool $archive): array {
        if (!access::can_manage()) {
            $keys = self::VIEW_ACTIONS;
        } else {
            $keys = $archive ? self::ARCHIVE_ACTIONS : self::JOB_ACTIONS;
        }
        $actions = [];
        foreach ($keys as $action) {
            $actions[$action] = self::get_label($action);
        }
        return $actions;
    }

    /**
     * Get the name of an action.
     *
     * @param string $action The action, e.g. 'activate'.
     * @return string Name of the action.
     * @throws \coding_exception If the action is unknown.
     */
    public static function get_label(string $action): string {
        if (!isset(self::LABELS[$action])) {
            throw new \coding_exception('Unknown bulk action: ' . $action);
        }
        return get_string(self::LABELS[$action], 'tool_capscheduler');
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Check and execute.

    /**
     * Check whether the action can be carried out for a job.
     *
     * - Restore and delete need an archived job, export works for all jobs,
     *   all other actions need a job that is not archived.
     * - Activate: the job must be inactive, meet the requirements of
     *   {@see job::can_activate()} and have no errors in the precheck.
     *   Warnings do not prevent it; the confirmation page mentions them.
     * - Deactivate: the job must be active.
     * - Run: no errors in the precheck; inactive jobs can run as well.
     *
     * @param string $action The action.
     * @param job $job The job.
     * @return string|null Why the job is skipped, or null if the action can be carried out.
     */
    public static function check(string $action, job $job): ?string {
        $archived = (bool) $job->get('archived');
        if (in_array($action, ['restore', 'delete'], true) && !$archived) {
            return get_string('bulk_skip_notarchived', 'tool_capscheduler');
        }
        if (in_array($action, self::JOB_ACTIONS, true) && $action !== 'export' && $archived) {
            return get_string('bulk_skip_archived', 'tool_capscheduler');
        }

        switch ($action) {
            case 'export':
                // Reverse jobs are not exported: their entries belong to the courses of this site.
                if ($job->is_reverse()) {
                    return get_string('bulk_skip_reverse', 'tool_capscheduler');
                }
                break;
            case 'activate':
                if ($job->get('enabled')) {
                    return get_string('bulk_skip_active', 'tool_capscheduler');
                }
                if (!$job->can_activate()) {
                    return get_string('bulk_skip_requirements', 'tool_capscheduler');
                }
                if ((new precheck($job))->has_errors()) {
                    return get_string('bulk_skip_precheck', 'tool_capscheduler');
                }
                break;
            case 'deactivate':
                if (!$job->get('enabled')) {
                    return get_string('bulk_skip_inactive', 'tool_capscheduler');
                }
                break;
            case 'run':
                if ((new precheck($job))->has_errors()) {
                    return get_string('bulk_skip_precheck', 'tool_capscheduler');
                }
                break;
        }
        return null;
    }

    /**
     * Carry out an action for several jobs.
     *
     * Every job is checked with {@see self::check()} first; jobs that do not
     * pass are skipped. Jobs that no longer exist are ignored.
     *
     * @param string $action The action.
     * @param int[] $jobids IDs of the jobs.
     * @param int|null $folderid Target folder for "move", 0 or null for no folder.
     * @return stdClass Result with "done" (names of the processed jobs) and
     *     "skipped" (objects with "name" and "reason").
     */
    public static function execute(string $action, array $jobids, ?int $folderid = null): stdClass {
        $result = (object) ['done' => [], 'skipped' => []];

        foreach (array_unique(array_map('intval', $jobids)) as $jobid) {
            $job = job::get_record(['id' => $jobid]);
            if (!$job) {
                continue;
            }
            $name = format_string($job->get('name'));
            // Jobs the action is not possible for are skipped and listed with the reason, see check().
            $reason = self::check($action, $job);
            if ($reason !== null) {
                $result->skipped[] = (object) ['name' => $name, 'reason' => $reason];
                continue;
            }

            switch ($action) {
                case 'activate':
                    $job->activate();
                    break;
                case 'deactivate':
                    job::deactivate($jobid, true);
                    break;
                case 'run':
                    // A run that cannot start (e.g. the job runs already) or does not succeed counts as skipped,
                    // with the error or the message of the run as reason. The run itself is in the history.
                    try {
                        $run = executor::run($job, run::ORIGIN_MANUAL);
                    } catch (\moodle_exception $exception) {
                        $result->skipped[] = (object) ['name' => $name, 'reason' => $exception->getMessage()];
                        continue 2;
                    }
                    if ((int) $run->get('status') !== run::STATUS_SUCCESS) {
                        $result->skipped[] = (object) ['name' => $name, 'reason' => (string) $run->get('message')];
                        continue 2;
                    }
                    break;
                case 'move':
                    $job->set('folderid', $folderid ?: null);
                    $job->update();
                    break;
                case 'archive':
                    $job->archive();
                    break;
                case 'restore':
                    $job->restore();
                    break;
                case 'delete':
                    $job->delete();
                    break;
            }
            $result->done[] = $name;
        }
        return $result;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Messages.

    /**
     * Build the message about the result of an action, shown on the job list.
     *
     * @param string $action The action.
     * @param stdClass $result Result of {@see self::execute()}.
     * @return string HTML of the message.
     */
    public static function result_message(string $action, stdClass $result): string {
        $message = get_string('bulk_done', 'tool_capscheduler', (object) [
            'action' => self::get_label($action),
            'count' => count($result->done),
        ]);
        if ($result->skipped) {
            $items = array_map(fn(stdClass $skipped): string => $skipped->name . ' – ' . $skipped->reason, $result->skipped);
            $message .= html_writer::div(get_string('bulk_skipped', 'tool_capscheduler', count($result->skipped)), 'mt-2')
                . html_writer::alist($items, ['class' => 'mb-0']);
        }
        return $message;
    }
}
