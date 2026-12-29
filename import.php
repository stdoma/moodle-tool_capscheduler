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
 * Import of jobs from an export file, see {@see \tool_capscheduler\local\import}.
 *
 * Two steps:
 * 1. Upload of the file (form import_form). The file is checked and stays in
 *    the draft area of the user.
 * 2. Preview (form import_preview_form): what was found on this site for
 *    every job, the choice of the jobs to import and their folders. After
 *    confirming, the jobs are created inactive and the job list shows how
 *    many were imported.
 *
 * Parameters:
 * - draftid: draft item ID of the uploaded file, for the second step (optional)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\form\import_form;
use tool_capscheduler\form\import_preview_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\import;
use tool_capscheduler\local\page_helper;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$draftid = optional_param('draftid', 0, PARAM_INT);

$url = new moodle_url('/admin/tool/capscheduler/import.php');
$returnurl = new moodle_url('/admin/tool/capscheduler/index.php');
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);
// Importing jobs is only for site administrators, see access.
access::require_manage();

$title = get_string('job_import', 'tool_capscheduler');
$PAGE->set_title($title);
$PAGE->navbar->add($title);

// Step 2: preview of the uploaded file and import of the chosen jobs.
if ($draftid) {
    $usercontext = context_user::instance($USER->id);
    $files = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $draftid, 'id DESC', false);
    if (!$files) {
        redirect($url, get_string('import_nofile', 'tool_capscheduler'), null, notification::NOTIFY_ERROR);
    }
    try {
        $data = import::parse(reset($files)->get_content());
    } catch (moodle_exception $exception) {
        redirect($url, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }
    $analyses = import::analyse($data);

    $form = new import_preview_form(new moodle_url($url, ['draftid' => $draftid]), [
        'analyses' => $analyses,
        'draftid' => $draftid,
    ], 'post', '', ['id' => 'tool-capscheduler-import']);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($formdata = $form->get_data()) {
        // New folders are created once per name, also if several jobs go into them.
        $newfolders = [];
        $count = 0;
        foreach ($analyses as $index => $analysis) {
            if ($analysis->errors || empty($formdata->import[$index])) {
                continue;
            }
            $choice = (string) ($formdata->folders[$index] ?? '0');
            if ($choice === 'new' && $analysis->folder) {
                $name = $analysis->folder['name'];
                $newfolders[$name] = $newfolders[$name] ?? import::create_folder($analysis->folder);
                $folderid = $newfolders[$name];
            } else {
                $folderid = (int) $choice;
                $folderid = $folderid && folder::record_exists($folderid) ? $folderid : null;
            }
            import::create_job($analysis, $folderid);
            $count++;
        }
        get_file_storage()->delete_area_files($usercontext->id, 'user', 'draft', $draftid);
        redirect($returnurl, get_string('import_done', 'tool_capscheduler', $count), null, notification::NOTIFY_SUCCESS);
    }

    // Number of selected jobs in the sticky footer, the import button only with a selection.
    $PAGE->requires->js_call_amd('tool_capscheduler/bulk_actions', 'init', [
        'tool-capscheduler-import',
        'input[type="checkbox"][name^="import["]',
        false,
    ]);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('import_preview', 'tool_capscheduler'));
    echo html_writer::tag('p', get_string('import_intro', 'tool_capscheduler'));
    $form->display();
    echo page_helper::noscript_sticky_footer();
    echo $OUTPUT->footer();
    die();
}

// Step 1: upload of the file. The file is checked before the preview is shown.
// "Continue" is only enabled when a file is chosen (amd/src/import_upload.js).
$form = new import_form($url, null, 'post', '', ['id' => 'tool-capscheduler-upload']);
$PAGE->requires->js_call_amd('tool_capscheduler/import_upload', 'init', ['tool-capscheduler-upload']);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
$error = null;
if ($formdata = $form->get_data()) {
    try {
        import::parse((string) $form->get_file_content('importfile'));
    } catch (moodle_exception $exception) {
        $error = $exception->getMessage();
    }
    if ($error === null) {
        redirect(new moodle_url($url, ['draftid' => $formdata->importfile]));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if ($error !== null) {
    echo $OUTPUT->notification($error, notification::NOTIFY_ERROR);
}
$form->display();
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->footer();
