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
 * Event: entries were removed from a reverse job on its entry page.
 *
 * Additional data (other):
 * - deleted: number of removed entries
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reverse_updated extends job_base {
    /**
     * Get the name of the event.
     *
     * @return string Name of the event.
     */
    public static function get_name() {
        return get_string('event_reverse_updated', 'tool_capscheduler');
    }

    /**
     * Get the description of the event.
     *
     * @return string Description of the event, in English.
     */
    public function get_description() {
        $deleted = (int) ($this->other['deleted'] ?? 0);
        return "The user with id '{$this->userid}' removed {$deleted} entries of the reverse job with id '{$this->objectid}'.";
    }

    /**
     * Get the entry page of the reverse job.
     *
     * @return \moodle_url|null The page.
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $this->objectid]);
    }
}
