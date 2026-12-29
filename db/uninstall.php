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

/**
 * Clean-up when the capability scheduler is uninstalled.
 *
 * Moodle removes the tables of the plugin, its settings, capabilities,
 * scheduled tasks, message providers and files on its own. This file only
 * removes what the plugin leaves in the tables of other components.
 *
 * The permission changes made by the jobs (role overrides) are kept on
 * purpose: they are the result of the jobs, and removing the plugin must not
 * change permissions in the site. To undo them, use the undo or the reverse
 * job before uninstalling. The settings page says so in advance; Moodle has
 * no place for such a note on its own confirmation page for admin tools. The
 * uninstall itself repeats the note, so it is also shown when the plugin is
 * removed on the command line.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove the data of the plugin in the tables of other components.
 *
 * The job list is a system report. The report builder stores it, together
 * with the filters every user has set, in its own tables. Deleting the report
 * through its persistent also deletes its columns, filters and the saved user
 * filters.
 *
 * Prints a note that the permissions set by the jobs stay.
 *
 * @return bool True on success.
 */
function xmldb_tool_capscheduler_uninstall() {
    global $OUTPUT;

    echo $OUTPUT->notification(get_string('setting_heading_uninstall_desc', 'tool_capscheduler'), 'info', false);

    $reports = \core_reportbuilder\local\models\report::get_records(['component' => 'tool_capscheduler']);
    foreach ($reports as $report) {
        $report->delete();
    }
    return true;
}
