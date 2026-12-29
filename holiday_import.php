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
 * Import of holidays from an iCalendar file (.ics), see {@see \tool_capscheduler\local\holiday::parse_ical()}.
 *
 * Two steps:
 * 1. Upload of the file (form holiday_upload_form). The file is checked and
 *    stays in the draft area of the user.
 * 2. Preview (form holiday_preview_form): the days of the file, new ones with
 *    the choice whether they are considered. Days on a weekend are not ticked
 *    and, if they stay so, not imported at all, as they do not count anyway.
 *    Days that exist already stay as they are (merge). After confirming, the
 *    list of holidays is shown.
 *
 * Parameters:
 * - draftid: draft item ID of the uploaded file, for the second step (optional)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\form\holiday_preview_form;
use tool_capscheduler\form\holiday_upload_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\holiday;
use tool_capscheduler\local\page_helper;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$draftid = optional_param('draftid', 0, PARAM_INT);

$url = new moodle_url('/admin/tool/capscheduler/holiday_import.php');
$returnurl = new moodle_url('/admin/tool/capscheduler/holidays.php');
admin_externalpage_setup('tool_capscheduler_holidays', '', null, $url);
// Importing holidays is only for site administrators, see access.
access::require_manage();

$title = get_string('holiday_import', 'tool_capscheduler');
$PAGE->set_title($title);
$PAGE->navbar->add($title);

// Step 2: preview of the uploaded file and import of the new days.
if ($draftid) {
    $usercontext = context_user::instance($USER->id);
    $files = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $draftid, 'id DESC', false);
    if (!$files) {
        redirect($url, get_string('import_nofile', 'tool_capscheduler'), null, notification::NOTIFY_ERROR);
    }
    try {
        $parsed = holiday::parse_ical(reset($files)->get_content());
    } catch (moodle_exception $exception) {
        redirect($url, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }
    // Days in the past are left out: they would be deleted by the scheduled task anyway.
    $today = holiday::day_of(time());
    $parsed->days = array_filter($parsed->days, fn(int $day): bool => $day >= $today, ARRAY_FILTER_USE_KEY);
    // Days that exist already, with whether they are considered: shown in the preview, but not changed.
    $existing = $DB->get_records_menu(holiday::TABLE, null, '', 'day, enabled');

    $form = new holiday_preview_form(new moodle_url($url, ['draftid' => $draftid]), [
        'parsed' => $parsed,
        'existing' => $existing,
        'draftid' => $draftid,
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($form->get_data()) {
        // The checkboxes are plain HTML in the table of the form, see holiday_preview_form. Days on a weekend
        // that are not ticked are not imported at all: they do not count anyway.
        $enabled = optional_param_array('enabled', [], PARAM_BOOL);
        $days = array_filter(
            $parsed->days,
            fn(int $day): bool => !empty($enabled[$day]) || !holiday::is_weekend($day),
            ARRAY_FILTER_USE_KEY
        );
        $count = holiday::add_days($days, $enabled);
        get_file_storage()->delete_area_files($usercontext->id, 'user', 'draft', $draftid);
        redirect($returnurl, get_string('holiday_import_done', 'tool_capscheduler', $count), null, notification::NOTIFY_SUCCESS);
    }

    $PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('holiday_import_preview', 'tool_capscheduler'));
    $form->display();
    echo page_helper::noscript_sticky_footer();
    echo $OUTPUT->footer();
    die();
}

// Step 1: upload of the file. The file is checked before the preview is shown.
// "Continue" is only enabled when a file is chosen (amd/src/import_upload.js).
$form = new holiday_upload_form($url, null, 'post', '', ['id' => 'tool-capscheduler-holidayupload']);
$PAGE->requires->js_call_amd('tool_capscheduler/import_upload', 'init', ['tool-capscheduler-holidayupload']);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
$error = null;
if ($formdata = $form->get_data()) {
    try {
        holiday::parse_ical((string) $form->get_file_content('holidayfile'));
    } catch (moodle_exception $exception) {
        $error = $exception->getMessage();
    }
    if ($error === null) {
        redirect(new moodle_url($url, ['draftid' => $formdata->holidayfile]));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('holiday_import_intro', 'tool_capscheduler'));
if ($error !== null) {
    echo $OUTPUT->notification($error, notification::NOTIFY_ERROR);
}
$form->display();
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->footer();
