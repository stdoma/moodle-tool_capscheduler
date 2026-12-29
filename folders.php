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
 * List of the folders with actions to add, edit and delete them.
 *
 * Folders can be deleted one by one (icon in the row) or several at once
 * (checkboxes and the bulk action in the sticky footer). Deleting a folder keeps
 * its jobs: they are moved out of the folder. The deletion is confirmed in a
 * modal; without JavaScript a confirmation page is shown instead.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_capscheduler\local\access;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\page_helper;

$delete = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$bulkaction = optional_param('bulkaction', '', PARAM_ALPHA);
$folderids = optional_param_array('folderids', [], PARAM_INT);

$url = new moodle_url('/admin/tool/capscheduler/folders.php');
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);
// Managing folders is only for site administrators, see access.
access::require_manage();

$title = get_string('folders', 'tool_capscheduler');
$PAGE->set_title($title);

// Delete a single folder.
if ($delete) {
    $folder = new folder($delete);
    if ($confirm && confirm_sesskey()) {
        $folder->delete();
        redirect(
            $url,
            get_string('folder_deleted', 'tool_capscheduler'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    // Confirmation page, used when JavaScript is not available.
    $a = (object) [
        'name' => format_string($folder->get('name')),
        'jobs' => $folder->count_jobs(true),
    ];
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('folder_deleteconfirm', 'tool_capscheduler', $a),
        new moodle_url($url, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

// Delete the selected folders.
if ($bulkaction === 'delete' && $folderids) {
    require_sesskey();
    if ($confirm) {
        $count = folder::delete_multiple($folderids);
        redirect(
            $url,
            get_string('folder_bulkdeleted', 'tool_capscheduler', $count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    // Confirmation page, used when JavaScript is not available.
    $jobs = 0;
    foreach ($folderids as $folderid) {
        if (folder::record_exists($folderid)) {
            $jobs += (new folder($folderid))->count_jobs(true);
        }
    }
    $a = (object) ['count' => count($folderids), 'jobs' => $jobs];
    $params = ['bulkaction' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()];
    foreach (array_values($folderids) as $index => $folderid) {
        $params['folderids[' . $index . ']'] = $folderid;
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('folder_bulkdeleteconfirm', 'tool_capscheduler', $a),
        new moodle_url($url, $params),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo html_writer::div(
    page_helper::back_button(new moodle_url('/admin/tool/capscheduler/index.php')),
    'mb-3'
);
echo $OUTPUT->heading($title);

echo html_writer::div(
    $OUTPUT->single_button(
        new moodle_url('/admin/tool/capscheduler/folder_edit.php'),
        get_string('folder_add', 'tool_capscheduler'),
        'get',
        ['type' => \core\output\single_button::BUTTON_PRIMARY]
    ),
    'mb-3'
);

$folders = folder::get_records_select('', [], 'sortorder ASC, name ASC');

if (!$folders) {
    echo $OUTPUT->notification(get_string('folder_none', 'tool_capscheduler'), 'info', false);
    echo $OUTPUT->footer();
    exit;
}

$togglegroup = 'tool-capscheduler-folders';

$table = new html_table();
$table->attributes['class'] = 'generaltable tool-capscheduler-table';
$table->responsive = false;
$table->head = [
    html_writer::checkbox('selectall', 1, false, '', [
        'class' => 'form-check-input',
        'data-action' => 'toggle',
        'data-toggle' => 'toggler',
        'data-togglegroup' => $togglegroup,
        'aria-label' => get_string('selectall'),
    ]),
    get_string('folder_name', 'tool_capscheduler'),
    get_string('folder_description', 'tool_capscheduler'),
    get_string('folder_jobs', 'tool_capscheduler'),
    get_string('actions'),
];
$table->colclasses = [
    'tool-capscheduler-col-select',
    '',
    '',
    'tool-capscheduler-col-count',
    'tool-capscheduler-col-actions',
];

$stripe = false;
foreach ($folders as $folder) {
    $folderid = $folder->get('id');
    $a = (object) [
        'name' => format_string($folder->get('name')),
        'jobs' => $folder->count_jobs(),
    ];

    $checkbox = html_writer::checkbox('folderids[]', $folderid, false, '', [
        'class' => 'form-check-input',
        'data-action' => 'toggle',
        'data-toggle' => 'target',
        'data-togglegroup' => $togglegroup,
        'data-jobs' => $a->jobs,
        'aria-label' => get_string('selectitem', 'core', $a->name),
    ]);
    $editlink = html_writer::link(
        new moodle_url('/admin/tool/capscheduler/folder_edit.php', ['id' => $folderid]),
        $OUTPUT->pix_icon('t/edit', get_string('edit'))
    );
    $deletelink = page_helper::delete_link(
        new moodle_url($url, ['delete' => $folderid]),
        new moodle_url($url, ['delete' => $folderid, 'confirm' => 1, 'sesskey' => sesskey()]),
        'folder_deleteconfirm',
        $a
    );

    // The number of jobs links to the job list with the folder filter set, see index.php.
    $jobs = $a->jobs;
    if ($a->jobs) {
        $jobs = html_writer::link(
            new moodle_url('/admin/tool/capscheduler/index.php', ['folder' => $folderid]),
            $a->jobs,
            ['title' => get_string('job_folder_filter', 'tool_capscheduler')]
        );
    }
    $row = new html_table_row([
        $checkbox,
        $a->name,
        format_text($folder->get('description'), $folder->get('descriptionformat')),
        $jobs,
        $editlink . ' ' . $deletelink,
    ]);
    if ($stripe) {
        $row->attributes['class'] = 'tool-capscheduler-stripe';
    }
    $stripe = !$stripe;
    $table->data[] = $row;
}

// Form around the table, so the checkboxes are sent with the bulk action.
echo html_writer::start_tag('form', [
    'id' => 'tool-capscheduler-folders-form',
    'method' => 'post',
    'action' => $url->out(false),
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 0]);
echo html_writer::table($table);

// Bulk action in the sticky footer, inside the form, so it also works without JavaScript; the footer is
// then shown below the table. With JavaScript, the button is enabled as soon as a folder is selected.
$content = html_writer::span(get_string('bulk_count', 'tool_capscheduler', 0), 'me-3', ['data-region' => 'count']) .
    html_writer::label(
        get_string('folder_withselected', 'tool_capscheduler'),
        'tool-capscheduler-folders-bulkaction',
        true,
        ['class' => 'me-2']
    ) .
    html_writer::select(
        ['delete' => get_string('delete')],
        'bulkaction',
        'delete',
        false,
        ['id' => 'tool-capscheduler-folders-bulkaction', 'class' => 'form-select w-auto me-2']
    ) .
    html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('bulk_apply', 'tool_capscheduler'),
        'data-region' => 'apply',
    ]);
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->render(new \core\output\sticky_footer(
    html_writer::div($content, 'd-flex align-items-center'),
    'justify-content-start'
));
echo html_writer::end_tag('form');

$PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
$PAGE->requires->js_call_amd('tool_capscheduler/bulk_actions', 'init', [
    'tool-capscheduler-folders-form',
    'input[name="folderids[]"]',
    false,
]);
$PAGE->requires->js_call_amd('tool_capscheduler/bulk_delete', 'init', [
    'tool-capscheduler-folders-form',
    'folder_bulkdeleteconfirm',
]);

echo $OUTPUT->footer();
