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

namespace tool_capscheduler\task;

use tool_capscheduler\local\prewarning;
use tool_capscheduler\local\scheduler;

/**
 * Runs the active jobs according to their schedule.
 *
 * Runs every 5 minutes by default; the interval is the longest delay of a
 * run and can be changed on the page of the scheduled tasks. The maximum
 * delay of the jobs must not be shorter, see {@see scheduler::get_task_interval()}.
 * First, runs that were interrupted are marked as failed;
 * then every due job is handled by {@see scheduler::run_job()}, and finally
 * the due pre-warnings are sent ({@see prewarning}). An error in one job does
 * not stop the others: it is written to the output of the task, and the job
 * is tried again with the next cron run, until its maximum delay has passed.
 * Cleaning up is done once a night by {@see daily_cleanup}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_jobs extends \core\task\scheduled_task {
    /**
     * Get the name of the task, shown on the page of the scheduled tasks.
     *
     * @return string Name of the task.
     */
    public function get_name(): string {
        return get_string('task_runjobs', 'tool_capscheduler');
    }

    /**
     * Mark interrupted runs as failed, handle the due jobs and send the due pre-warnings.
     */
    public function execute(): void {
        \core_php_time_limit::raise();
        $now = time();

        foreach (scheduler::fail_interrupted_runs() as $run) {
            mtrace('Interrupted run ' . $run->get('id') . ' of job ' . $run->get('jobid') . ' marked as failed.');
        }

        foreach (scheduler::get_due_jobs($now) as $job) {
            try {
                foreach (scheduler::run_job($job, $now) as $run) {
                    mtrace('Job ' . $job->get('id') . ' "' . $job->get('name') . '": ' . $run->get_status_name() . '.');
                }
            } catch (\Throwable $exception) {
                mtrace('Job ' . $job->get('id') . ' "' . $job->get('name') . '": ' . $exception->getMessage());
            }
        }

        // Pre-warnings after the runs, so a next run calculated just now is announced as well.
        foreach (prewarning::get_due_jobs($now) as $job) {
            try {
                prewarning::send($job, $now);
                mtrace('Job ' . $job->get('id') . ' "' . $job->get('name') . '": pre-warning sent.');
            } catch (\Throwable $exception) {
                mtrace('Job ' . $job->get('id') . ' "' . $job->get('name') . '": ' . $exception->getMessage());
            }
        }
    }
}
