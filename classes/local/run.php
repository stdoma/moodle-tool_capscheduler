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

use core\persistent;
use tool_capscheduler\event;

/**
 * A run of a job: one execution, started by the schedule or by hand.
 *
 * A run is created with the status "running" when the execution starts
 * ({@see self::start()}) and gets its final status when it ends
 * ({@see self::finish()}). The single permission changes of the run are
 * logged in the table of {@see change}.
 *
 * The name of the job at the time of the run is stored with it, and the
 * number of changes per result ({@see self::set_counts()}), so the summary
 * stays when the single changes are deleted at the end of the retention
 * period ({@see cleanup::purge_details()}); the runs themselves stay. Runs
 * are deleted with their job ({@see job::before_delete()}).
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run extends persistent {
    /** @var string Database table of this persistent. */
    const TABLE = 'tool_capscheduler_run';

    /** @var int Started by the schedule (scheduled task). */
    const ORIGIN_SCHEDULE = 0;

    /** @var int Started by hand ("Run now"). */
    const ORIGIN_MANUAL = 1;

    /** @var int Undo of an earlier run. */
    const ORIGIN_UNDO = 2;

    /** @var int Started on the command line (cli/run_job.php). */
    const ORIGIN_CLI = 3;

    /** @var int The run has started and not finished yet. */
    const STATUS_RUNNING = 0;

    /** @var int All changes were made. */
    const STATUS_SUCCESS = 1;

    /** @var int The run failed; its changes were rolled back. */
    const STATUS_FAILED = 2;

    /** @var int The scheduled run could not start within the maximum delay. */
    const STATUS_MISSED = 3;

    /** @var int The precheck found errors, so nothing was changed. */
    const STATUS_ABORTED = 4;

    /** @var string[] Fields with the number of changes, keyed by change::RESULT_* constant. */
    const COUNT_FIELDS = [
        change::RESULT_CHANGED => 'countchanged',
        change::RESULT_UNCHANGED => 'countunchanged',
        change::RESULT_SKIPPED => 'countskipped',
        change::RESULT_ERROR => 'counterror',
    ];

    // ----------------------------------------------------------------------------------------------------------------
    // Definition of the properties.

    /**
     * Define the properties of a run.
     *
     * @return array Property definitions as expected by {@see \core\persistent}.
     */
    protected static function define_properties(): array {
        return [
            // Job of the run.
            'jobid' => [
                'type' => PARAM_INT,
            ],
            // Name of the job at the time of the run.
            'jobname' => [
                'type' => PARAM_TEXT,
                'default' => '',
            ],
            'origin' => [
                'type' => PARAM_INT,
                'default' => self::ORIGIN_SCHEDULE,
                'choices' => [self::ORIGIN_SCHEDULE, self::ORIGIN_MANUAL, self::ORIGIN_UNDO, self::ORIGIN_CLI],
            ],
            'status' => [
                'type' => PARAM_INT,
                'default' => self::STATUS_RUNNING,
                'choices' => [
                    self::STATUS_RUNNING,
                    self::STATUS_SUCCESS,
                    self::STATUS_FAILED,
                    self::STATUS_MISSED,
                    self::STATUS_ABORTED,
                ],
            ],
            // Planned run time of a scheduled run; null for manual runs.
            'timescheduled' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'timestarted' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'timefinished' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // User who started the run; null for runs of the schedule.
            'userid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Run that is undone by this run.
            'revertofrunid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Summary or error message of the run.
            'message' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Number of changes per result, see set_counts(). They stay when the single changes are deleted.
            'countchanged' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'countunchanged' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'countskipped' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'counterror' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            // Set when the single changes were deleted at the end of the retention period.
            'detailspurged' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
        ];
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Start and finish.

    /**
     * Start a run of a job: save it with the status "running".
     *
     * @param job $job The job.
     * @param int $origin One of the ORIGIN_* constants.
     * @param int|null $timescheduled Planned run time of a scheduled run, null for others.
     * @param int|null $revertofrunid ID of the run that is undone, for an undo run; null for others.
     * @return self The saved run.
     */
    public static function start(job $job, int $origin, ?int $timescheduled = null, ?int $revertofrunid = null): self {
        global $USER;

        $run = new self(0, (object) [
            'jobid' => $job->get('id'),
            'jobname' => $job->get('name'),
            'origin' => $origin,
            'status' => self::STATUS_RUNNING,
            'timescheduled' => $timescheduled,
            'timestarted' => time(),
            'userid' => self::is_started_by_user($origin) && !empty($USER->id) ? (int) $USER->id : null,
            'revertofrunid' => $revertofrunid,
        ]);
        return $run->create();
    }

    /**
     * Finish the run with its final status, and log it.
     *
     * A failed or aborted run is reported, and the job may be deactivated
     * after several failures in a row, see {@see run_problem::handle_finished()}.
     * A problem with this must not hide the result of the run, so it is only
     * shown as debugging message.
     *
     * @param int $status One of the STATUS_* constants except STATUS_RUNNING.
     * @param string|null $message Summary or error message.
     * @throws \coding_exception If the run is finished already or the status is "running".
     */
    public function finish(int $status, ?string $message = null): void {
        if ((int) $this->get('status') !== self::STATUS_RUNNING) {
            throw new \coding_exception('The run is finished already.');
        }
        if ($status === self::STATUS_RUNNING) {
            throw new \coding_exception('A run cannot be finished with the status "running".');
        }
        $this->set('status', $status);
        $this->set('message', $message);
        $this->set('timefinished', time());
        $this->update();
        event\run_completed::create_from_run($this)->trigger();

        try {
            run_problem::handle_finished($this);
        } catch (\Throwable $exception) {
            debugging('Problem with run ' . $this->get('id') . ' could not be handled: ' . $exception->getMessage());
        }
    }

    /**
     * Whether the run did not end successfully: failed, aborted by the precheck or missed.
     *
     * @return bool True for these results; false for successful and running runs.
     */
    public function has_failed(): bool {
        return in_array((int) $this->get('status'), [self::STATUS_FAILED, self::STATUS_ABORTED, self::STATUS_MISSED], true);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Number of changes.

    /**
     * Set the number of changes per result, as returned by {@see change::add()}.
     *
     * Only set in the run, not saved: they are saved with {@see self::finish()}.
     * So the numbers are only kept if the changes were committed; if the run
     * fails and its changes are rolled back, they are not set at all.
     *
     * @param int[] $counts Number of changes, keyed by change::RESULT_* constant; missing results count 0.
     */
    public function set_counts(array $counts): void {
        foreach (self::COUNT_FIELDS as $result => $field) {
            $this->set($field, (int) ($counts[$result] ?? 0));
        }
    }

    /**
     * Get the number of changes per result.
     *
     * @return int[] Number of changes, keyed by change::RESULT_* constant; every result is included.
     */
    public function get_counts(): array {
        $counts = [];
        foreach (self::COUNT_FIELDS as $result => $field) {
            $counts[$result] = (int) $this->get($field);
        }
        return $counts;
    }

    /**
     * Get the number of all changes of the run, whatever their result.
     *
     * @return int Number of changes.
     */
    public function get_change_count(): int {
        return array_sum($this->get_counts());
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Reading.

    /**
     * Get the last run of a job.
     *
     * @param int $jobid ID of the job.
     * @return self|null The run started last, or null if the job has not run yet.
     */
    public static function get_last_for_job(int $jobid): ?self {
        $runs = self::get_records_select('jobid = ?', [$jobid], 'timestarted DESC, id DESC', '*', 0, 1);
        return $runs ? reset($runs) : null;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Messages.

    /**
     * Describe the result of the run for a notification on the job list.
     *
     * - Successful: number of changed and unchanged permissions; for an undo,
     *   the number of reset and skipped permissions.
     * - Aborted: the reason from the precheck.
     * - Failed (or not finished): the error message; all changes were rolled back.
     *
     * @return string The message.
     */
    public function get_result_message(): string {
        $a = (object) [
            'name' => format_string($this->get('jobname')),
            'message' => (string) $this->get('message'),
        ];
        switch ((int) $this->get('status')) {
            case self::STATUS_SUCCESS:
                $counts = $this->get_counts();
                $a->changed = $counts[change::RESULT_CHANGED];
                $a->unchanged = $counts[change::RESULT_UNCHANGED];
                $a->skipped = $counts[change::RESULT_SKIPPED];
                $key = (int) $this->get('origin') === self::ORIGIN_UNDO ? 'undo_done' : 'run_done';
                return get_string($key, 'tool_capscheduler', $a);
            case self::STATUS_ABORTED:
                return get_string('run_aborted', 'tool_capscheduler', $a);
            default:
                return get_string('run_failed', 'tool_capscheduler', $a);
        }
    }

    /**
     * Summarise the result of the run in a few words, for the history.
     *
     * Successful runs: the number of changes per result, e.g. "12 changed · 3 unchanged".
     * Other runs: their message.
     *
     * @return string The summary, safe for HTML.
     */
    public function get_summary(): string {
        if ((int) $this->get('status') !== self::STATUS_SUCCESS) {
            return s((string) $this->get('message'));
        }
        $labels = [
            change::RESULT_CHANGED => 'run_change_changed',
            change::RESULT_UNCHANGED => 'run_change_unchanged',
            change::RESULT_SKIPPED => 'run_change_skipped',
            change::RESULT_ERROR => 'run_change_error',
        ];
        $parts = [];
        foreach ($this->get_counts() as $result => $count) {
            if ($count) {
                $parts[] = $count . ' ' . get_string($labels[$result], 'tool_capscheduler');
            }
        }
        return $parts ? implode(' · ', $parts) : get_string('run_summary_none', 'tool_capscheduler');
    }

    /**
     * Get the name of the status of the run, e.g. "Successful".
     *
     * @return string Name of the status.
     */
    public function get_status_name(): string {
        $keys = [
            self::STATUS_RUNNING => 'run_status_running',
            self::STATUS_SUCCESS => 'run_status_success',
            self::STATUS_FAILED => 'run_status_failed',
            self::STATUS_MISSED => 'run_status_missed',
            self::STATUS_ABORTED => 'run_status_aborted',
        ];
        return get_string($keys[(int) $this->get('status')], 'tool_capscheduler');
    }

    /**
     * Get the name of an origin of a run, e.g. "Schedule" or "Command line".
     *
     * @param int $origin One of the ORIGIN_* constants.
     * @return string Name of the origin.
     */
    public static function get_origin_name(int $origin): string {
        $keys = [
            self::ORIGIN_SCHEDULE => 'run_origin_schedule',
            self::ORIGIN_MANUAL => 'run_origin_manual',
            self::ORIGIN_UNDO => 'run_origin_undo',
            self::ORIGIN_CLI => 'run_origin_cli',
        ];
        return get_string($keys[$origin], 'tool_capscheduler');
    }

    /**
     * Check whether runs of an origin are started by a user, who is then stored with the run.
     *
     * Runs by the schedule and on the command line have no user: the scheduled
     * task and the command line script act as the system, not as a person.
     *
     * @param int $origin One of the ORIGIN_* constants.
     * @return bool True for manual runs and undo.
     */
    public static function is_started_by_user(int $origin): bool {
        return $origin === self::ORIGIN_MANUAL || $origin === self::ORIGIN_UNDO;
    }

    /**
     * Describe what started the run, with the name of the user for manual runs, e.g. "Manual (Anja Viehweger)".
     *
     * @return string Origin of the run, safe for HTML.
     */
    public function get_trigger_name(): string {
        $name = self::get_origin_name((int) $this->get('origin'));
        if ($this->get('userid') && ($user = \core_user::get_user($this->get('userid')))) {
            $name .= ' (' . s(fullname($user)) . ')';
        }
        return $name;
    }
}
