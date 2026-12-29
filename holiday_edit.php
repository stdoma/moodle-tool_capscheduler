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
 * Add a holiday by hand, see {@see \tool_capscheduler\form\holiday_form}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\form\holiday_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\holiday;
use tool_capscheduler\local\page_helper;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$url = new moodle_url('/admin/tool/capscheduler/holiday_edit.php');
$returnurl = new moodle_url('/admin/tool/capscheduler/holidays.php');
admin_externalpage_setup('tool_capscheduler_holidays', '', null, $url);
// Adding holidays is only for site administrators, see access.
access::require_manage();

$form = new holiday_form($url);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $holiday = new holiday(0, (object) ['day' => holiday::day_of((int) $data->day), 'name' => $data->name]);
    $holiday->create();
    redirect($returnurl, get_string('holiday_added', 'tool_capscheduler'), null, notification::NOTIFY_SUCCESS);
}

$title = get_string('holiday_add', 'tool_capscheduler');
$PAGE->set_title($title);
$PAGE->navbar->add($title);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->footer();
