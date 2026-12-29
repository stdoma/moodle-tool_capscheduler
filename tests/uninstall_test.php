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

use context_system;
use core_reportbuilder\system_report_factory;
use tool_capscheduler\reportbuilder\local\systemreports\jobs;

/**
 * Unit tests for the clean-up when the plugin is uninstalled.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_tool_capscheduler_uninstall')]
final class uninstall_test extends \advanced_testcase {
    /**
     * Uninstalling removes the system reports of the plugin, but not those of other components, and prints a note.
     */
    public function test_uninstall_removes_reports(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/admin/tool/capscheduler/db/uninstall.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        foreach (['jobs', 'archive'] as $area) {
            system_report_factory::create(jobs::class, context_system::instance(), 'tool_capscheduler', $area);
        }
        $this->assertEquals(2, $DB->count_records('reportbuilder_report', ['component' => 'tool_capscheduler']));
        $others = $DB->count_records_select('reportbuilder_report', 'component <> ?', ['tool_capscheduler']);

        // The note that the permissions stay; only its start is checked, as the notification may escape characters.
        $note = get_string('setting_heading_uninstall_desc', 'tool_capscheduler');
        $this->expectOutputRegex('/' . preg_quote(substr($note, 0, 20), '/') . '/');
        $this->assertTrue(xmldb_tool_capscheduler_uninstall());

        $this->assertEquals(0, $DB->count_records('reportbuilder_report', ['component' => 'tool_capscheduler']));
        $this->assertEquals($others, $DB->count_records_select('reportbuilder_report', 'component <> ?', ['tool_capscheduler']));
    }
}
