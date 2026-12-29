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
 * Confirmation page for actions on several jobs at once.
 *
 * Opened from the sticky footer of the job list (index.php) with the chosen
 * action and the selected jobs. The page shows for every job whether the
 * action is carried out or skipped, and why. For "Move to folder" the target
 * folder is chosen here. After confirming, the action is carried out and the
 * job list shows the result. "Export" needs no confirmation: the file is
 * downloaded directly and the job list stays open. Users who can only view
 * the jobs can only export them, see {@see \tool_capscheduler\local\bulk::get_actions()}.
 *
 * Parameters (POST):
 * - bulkaction: the action, see {@see \tool_capscheduler\local\bulk}
 * - ids[]: IDs of the selected jobs
 * - archived: 1 if the action comes from the archive tab
 * - folderid: target folder for "Move to folder", 0 for no folder
 * - confirm: 1 to carry out the action
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\local\bulk;
use tool_capscheduler\local\export;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\page_helper;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$archived = optional_param('archived', 0, PARAM_BOOL);
$url = new moodle_url('/admin/tool/capscheduler/bulk.php');
$returnurl = new moodle_url('/admin/tool/capscheduler/index.php', $archived ? ['archived' => 1] : []);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);
require_sesskey();

$action = required_param('bulkaction', PARAM_ALPHA);
$jobids = optional_param_array('ids', [], PARAM_INT);
$folderid = optional_param('folderid', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

if (!array_key_exists($action, bulk::get_actions($archived))) {
    redirect($returnurl);
}
if (!$jobids) {
    redirect($returnurl, get_string('bulk_noselection', 'tool_capscheduler'), null, notification::NOTIFY_WARNING);
}
if ($folderid && !folder::record_exists($folderid)) {
    $folderid = 0;
}

// Export needs no confirmation: the file is downloaded and the job list stays open.
if ($action === 'export') {
    export::send($jobids);
}

// Carry out the action and show the result on the job list.
if ($confirm) {
    // Running several jobs can take a while; the PHP time limit must not stop it halfway.
    core_php_time_limit::raise();
    $result = bulk::execute($action, $jobids, $folderid);
    redirect(
        $returnurl,
        bulk::result_message($action, $result),
        null,
        $result->skipped ? notification::NOTIFY_WARNING : notification::NOTIFY_SUCCESS
    );
}

// Check every job: carried out or skipped, and why. For activating and running, with the result of the precheck.
$bulktable = page_helper::bulk_table($action, $jobids);
$processable = $bulktable->processable;

$label = bulk::get_label($action);
$PAGE->set_title($label);
$PAGE->navbar->add($label);

echo $OUTPUT->header();
$title = get_string('bulk_title', 'tool_capscheduler', (object) ['action' => $label, 'count' => $bulktable->count]);
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('bulk_intro', 'tool_capscheduler'));
echo $bulktable->html;

// Sticky footer: the target folder for "Move to folder", the action and cancel.
// The selected jobs are sent again as hidden fields.
$hidden = ['sesskey' => sesskey(), 'bulkaction' => $action, 'archived' => (int) $archived, 'confirm' => 1];
$content = '';
foreach ($hidden as $name => $value) {
    $content .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
foreach ($jobids as $jobid) {
    $content .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'ids[]', 'value' => (int) $jobid]);
}
if ($action === 'move') {
    $content .= html_writer::label(
        get_string('bulk_folder', 'tool_capscheduler'),
        'tool-capscheduler-bulk-folder',
        false,
        ['class' => 'me-2']
    ) .
        html_writer::select(
            [0 => get_string('job_folder_none', 'tool_capscheduler')] + folder::get_options(),
            'folderid',
            $folderid,
            false,
            ['id' => 'tool-capscheduler-bulk-folder', 'class' => 'form-select w-auto me-3']
        );
}
$buttonattributes = ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => $label];
if (!$processable) {
    $buttonattributes['disabled'] = 'disabled';
}
$content .= html_writer::empty_tag('input', $buttonattributes) .
    html_writer::link($returnurl, get_string('cancel'), ['class' => 'btn btn-secondary ms-2']);
if (!$processable) {
    $content .= html_writer::span(get_string('bulk_noaction', 'tool_capscheduler'), 'ms-3 text-danger');
}
$form = html_writer::tag('form', $content, [
    'method' => 'post',
    'action' => $url->out(false),
    'class' => 'd-flex align-items-center',
]);
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->render(new \core\output\sticky_footer($form, 'justify-content-start'));

echo $OUTPUT->footer();
