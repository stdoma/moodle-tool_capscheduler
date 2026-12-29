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

/**
 * Runs the active jobs according to their schedule. Used by the scheduled task {@see \tool_capscheduler\task\run_jobs}.
 *
 * The next run of every job is stored in the field nextrun. It is only
 * calculated again when the schedule changes, when the job is activated
 * ({@see job::before_update()}) and here, after a due run was handled. So a
 * due run cannot get lost because the job was saved in the meantime.
 *
 * A due run is carried out if it can start within the maximum delay of the
 * job (or the global setting). Otherwise it is logged as "missed" and nothing
 * is changed. If cron did not run for a while and several run times passed,
 * only the last of them can still be carried out; the earlier ones are logged
 * as missed.
 *
 * Runs that are still "running" although nobody works on them any more, e.g.
 * because the server was restarted during a run, are marked as failed.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scheduler {
    /** @var int Maximum number of missed run times that are logged for one job at once. */
    const MAX_MISSED = 50;

    /** @var int Maximum number of task runs looked at to find the interval of the scheduled task. */
    const INTERVAL_STEPS = 1440;

    // ----------------------------------------------------------------------------------------------------------------
    // Interrupted runs.

    /**
     * Mark runs as failed that are still "running" but were interrupted.
     *
     * A run holds the lock of its job while it works ({@see executor::run()}).
     * If the lock of the job is free, nobody works on the run any more. Its
     * changes were made in one transaction, so either all of them were saved
     * and logged, or none.
     *
     * @return run[] The runs marked as failed.
     */
    public static function fail_interrupted_runs(): array {
        $factory = \core\lock\lock_config::get_lock_factory('tool_capscheduler');
        $failed = [];
        foreach (run::get_records(['status' => run::STATUS_RUNNING], 'id') as $run) {
            $lock = $factory->get_lock('job_' . $run->get('jobid'), 0);
            if (!$lock) {
                // The job is running right now.
                continue;
            }
            try {
                $run->finish(run::STATUS_FAILED, get_string('run_message_interrupted', 'tool_capscheduler'));
                $failed[] = $run;
            } finally {
                $lock->release();
            }
        }
        return $failed;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Due runs.

    /**
     * Get the active jobs whose next run is due.
     *
     * @param int $now The current time.
     * @return job[] The jobs, the one due longest first, as a list.
     */
    public static function get_due_jobs(int $now): array {
        // Depending on the Moodle version, the records are keyed by ID or not; always return a list.
        return array_values(job::get_records_select(
            'enabled = 1 AND archived = 0 AND nextrun IS NOT NULL AND nextrun <= ?',
            [$now],
            'nextrun ASC, id ASC'
        ));
    }

    /**
     * Handle the due runs of a job: carry out the last one or log it as missed, and calculate the next run.
     *
     * If the job is running right now, e.g. started by hand, nothing is
     * carried out: the run is tried again with the next cron run, until the
     * maximum delay has passed. Missed runs are reported in one notification
     * ({@see run_problem::report_missed()}).
     *
     * @param job $job The job.
     * @param int $now The current time.
     * @return run[] The runs that were logged: missed ones and the carried out one.
     */
    public static function run_job(job $job, int $now): array {
        $times = self::get_due_times($job, $now);
        if (!$times) {
            return [];
        }
        $last = array_pop($times);
        if ($now - $last > self::get_maxdelay($job)) {
            $times[] = $last;
            $last = null;
        }

        $runs = [];
        foreach ($times as $time) {
            $runs[] = self::log_missed($job, $time);
        }
        // All missed run times of this task run in one notification.
        run_problem::report_missed($job, $runs, self::get_maxdelay($job));
        if ($last !== null) {
            try {
                $runs[] = executor::run($job, run::ORIGIN_SCHEDULE, $last);
            } catch (\moodle_exception $exception) {
                if ($exception->errorcode !== 'error_runlocked') {
                    throw $exception;
                }
                // The job runs already: keep the run as next run, so it is tried again.
                self::set_nextrun($job, $last);
                return $runs;
            }
        }
        self::set_nextrun($job, $job->calculate_nextrun($now));
        return $runs;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Interval of the scheduled task.

    /**
     * Get the interval of the scheduled task, i.e. the longest time between two of its runs.
     *
     * A run can be delayed by up to this time, so the maximum delay of a job
     * must not be shorter. The schedule of the task can be changed on the
     * page of the scheduled tasks; the runs of the next day are looked at.
     *
     * @return int|null Interval in seconds, or null if the task is disabled or never runs.
     */
    public static function get_task_interval(): ?int {
        $task = \core\task\manager::get_scheduled_task(\tool_capscheduler\task\run_jobs::class);
        if (!$task || $task->get_disabled()) {
            return null;
        }
        $start = $task->get_next_scheduled_time(time());
        if ($start >= \core\task\scheduled_task::NEVER_RUN_TIME) {
            return null;
        }

        $interval = 0;
        $previous = $start;
        for ($i = 0; $i < self::INTERVAL_STEPS && $previous < $start + DAYSECS; $i++) {
            // The next run time after the previous one.
            $next = $task->get_next_scheduled_time($previous);
            if ($next <= $previous || $next >= \core\task\scheduled_task::NEVER_RUN_TIME) {
                break;
            }
            $interval = max($interval, $next - $previous);
            $previous = $next;
        }
        return $interval ?: null;
    }

    /**
     * Get the jobs that cannot run, because their maximum delay is shorter than the interval of the scheduled task.
     *
     * Jobs without an own maximum delay use the global setting. Archived jobs
     * are left out.
     *
     * @param int $interval Interval of the scheduled task in seconds, see {@see self::get_task_interval()}.
     * @return job[] The jobs, sorted by name.
     */
    public static function get_jobs_with_short_maxdelay(int $interval): array {
        $select = 'archived = 0 AND (maxdelay < :interval';
        if ((int) get_config('tool_capscheduler', 'maxdelay') < $interval) {
            $select .= ' OR maxdelay IS NULL';
        }
        $select .= ')';
        return job::get_records_select($select, ['interval' => $interval], 'name ASC, id ASC');
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Get the run times of a job that are due, from its stored next run up to now.
     *
     * If very many run times passed, only the last ones are returned, see
     * {@see self::MAX_MISSED}.
     *
     * @param job $job The job.
     * @param int $now The current time.
     * @return int[] Run times as Unix timestamps, earliest first; empty if nothing is due.
     */
    private static function get_due_times(job $job, int $now): array {
        $times = [];
        $time = $job->get('nextrun') === null ? null : (int) $job->get('nextrun');
        while ($time !== null && $time <= $now) {
            $times[] = $time;
            if (count($times) > self::MAX_MISSED + 1) {
                array_shift($times);
            }
            $time = $job->calculate_nextrun($time);
        }
        return $times;
    }

    /**
     * Get the maximum delay of a job: its own one, or the global setting.
     *
     * @param job $job The job.
     * @return int Maximum delay in seconds.
     */
    private static function get_maxdelay(job $job): int {
        if ($job->get('maxdelay') !== null) {
            return (int) $job->get('maxdelay');
        }
        return (int) get_config('tool_capscheduler', 'maxdelay');
    }

    /**
     * Log a run time of a job as missed. Nothing is changed.
     *
     * @param job $job The job.
     * @param int $time The missed run time.
     * @return run The finished run with the status "missed".
     */
    private static function log_missed(job $job, int $time): run {
        $run = run::start($job, run::ORIGIN_SCHEDULE, $time);
        $maxdelay = format_time(self::get_maxdelay($job));
        $run->finish(run::STATUS_MISSED, get_string('run_message_missed', 'tool_capscheduler', $maxdelay));
        return $run;
    }

    /**
     * Store the next run of a job, directly in the database.
     *
     * Saving the job would be a change of the job; this only updates the
     * scheduling information, like the last run in {@see executor}. The
     * given job object keeps its old value.
     *
     * @param job $job The job.
     * @param int|null $nextrun The next run, or null if there is none.
     */
    private static function set_nextrun(job $job, ?int $nextrun): void {
        global $DB;

        $DB->set_field(job::TABLE, 'nextrun', $nextrun, ['id' => $job->get('id')]);
    }
}
