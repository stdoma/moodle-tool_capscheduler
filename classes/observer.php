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

namespace tool_capscheduler;

use tool_capscheduler\local\cleanup;

/**
 * Observers of events of Moodle core, registered in db/events.php.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A course category was deleted: handle it as target of jobs, see {@see cleanup::target_deleted()}.
     *
     * @param \core\event\course_category_deleted $event The event.
     */
    public static function course_category_deleted(\core\event\course_category_deleted $event): void {
        cleanup::target_deleted((int) $event->contextid, (string) ($event->other['name'] ?? $event->objectid));
    }

    /**
     * A course was deleted: handle it as target of jobs, see {@see cleanup::target_deleted()}.
     *
     * @param \core\event\course_deleted $event The event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        cleanup::target_deleted((int) $event->contextid, (string) ($event->other['fullname'] ?? $event->objectid));
    }
}
