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
 * Download of a job as JSON file, see {@see \tool_capscheduler\local\export}.
 *
 * Opened from the menu of a job in the job list. Several jobs at once are
 * exported through the sticky footer of the job list (bulk.php).
 *
 * Parameters:
 * - id: the job (required)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\local\export;
use tool_capscheduler\local\job;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, new moodle_url('/admin/tool/capscheduler/export.php', ['id' => $id]));
require_sesskey();

$job = new job($id);
// Reverse jobs are not exported: their entries belong to the courses of this site.
if ($job->is_reverse()) {
    throw new moodle_exception('error_reverseexport', 'tool_capscheduler');
}
export::send([$job->get('id')]);
