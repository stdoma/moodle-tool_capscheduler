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

use tool_capscheduler\local\job;

/**
 * Base class of the events about a job.
 *
 * The object of the event is the job. All events of the plugin are logged in
 * the system context, like its pages. As Moodle expects, the descriptions are
 * in English and not translated.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class job_base extends \core\event\base {
    /**
     * Set the basic data of the event. Subclasses change crud where needed.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = job::TABLE;
    }

    /**
     * Create the event for a job.
     *
     * @param int $jobid ID of the job.
     * @param array $other Additional data of the event, see the subclass.
     * @return static The event, not triggered yet.
     */
    public static function create_for_job(int $jobid, array $other = []): static {
        return static::create([
            'objectid' => $jobid,
            'context' => \context_system::instance(),
            'other' => $other,
        ]);
    }

    /**
     * Get the settings page of the job.
     *
     * @return \moodle_url|null The page.
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $this->objectid]);
    }

    /**
     * The plugin's data is not part of course backups, so the object is not mapped when logs are restored.
     *
     * @return array Mapping of the object ID.
     */
    public static function get_objectid_mapping() {
        return ['db' => job::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * The additional data contains no IDs that need mapping when logs are restored.
     *
     * @return bool False, nothing to map.
     */
    public static function get_other_mapping() {
        return false;
    }
}
