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
 * Event: a job was exported to a file. Exporting several jobs triggers one event per job.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job_exported extends job_base {
    /**
     * Set the basic data of the event.
     */
    protected function init() {
        parent::init();
        $this->data['crud'] = 'r';
    }

    /**
     * Get the name of the event.
     *
     * @return string Name of the event.
     */
    public static function get_name() {
        return get_string('event_job_exported', 'tool_capscheduler');
    }

    /**
     * Get the description of the event.
     *
     * @return string Description of the event, in English.
     */
    public function get_description() {
        return "The user with id '{$this->userid}' exported the job with id '{$this->objectid}'.";
    }
}
