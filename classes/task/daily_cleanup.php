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

use tool_capscheduler\local\cleanup;
use tool_capscheduler\local\holiday;

/**
 * Cleans up the plugin once a night.
 *
 * - Deletes the single changes of runs older than the retention period, see
 *   {@see cleanup::purge_details()}. The runs stay in the history with the
 *   number of their changes.
 * - Deletes holidays in the past, they are not needed any more, see
 *   {@see holiday::delete_past()}.
 *
 * Runs at a random minute after 3 am by default, so it does not compete with
 * the runs of the jobs ({@see run_jobs}), which run every few minutes.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class daily_cleanup extends \core\task\scheduled_task {
    /**
     * Get the name of the task, shown on the page of the scheduled tasks.
     *
     * @return string Name of the task.
     */
    public function get_name(): string {
        return get_string('task_dailycleanup', 'tool_capscheduler');
    }

    /**
     * Delete old change details and past holidays.
     */
    public function execute(): void {
        \core_php_time_limit::raise();
        $now = time();

        $runs = cleanup::purge_details($now);
        if ($runs) {
            mtrace('Change details of ' . $runs . ' run(s) deleted at the end of the retention period.');
        }

        $deleted = holiday::delete_past($now);
        if ($deleted) {
            mtrace($deleted . ' past holiday(s) deleted.');
        }
    }
}
