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

namespace tool_capscheduler\event;

/**
 * Event: a job was deactivated, by hand, because its configuration or content changed, or after failures.
 *
 * Additional data (other):
 * - manual: true if deactivated by hand, false if deactivated by a change or by failures
 * - failures: number of failed runs in a row, if deactivated because of them (optional)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job_deactivated extends job_base {
    /**
     * Get the name of the event.
     *
     * @return string Name of the event.
     */
    public static function get_name() {
        return get_string('event_job_deactivated', 'tool_capscheduler');
    }

    /**
     * Get the description of the event.
     *
     * @return string Description of the event, in English.
     */
    public function get_description() {
        if (!empty($this->other['manual'])) {
            return "The user with id '{$this->userid}' deactivated the job with id '{$this->objectid}'.";
        }
        if (!empty($this->other['failures'])) {
            return "The job with id '{$this->objectid}' was deactivated automatically after " .
                "{$this->other['failures']} failed or aborted scheduled runs in a row.";
        }
        return "The job with id '{$this->objectid}' was deactivated by a change of its configuration or content, " .
            "made by the user with id '{$this->userid}'.";
    }
}
