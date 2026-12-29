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
 * Entries of a reverse job of the capability scheduler.
 *
 * A reverse job has no targets and rules, but one entry per course category
 * or course, role and capability: the permission it restores and the
 * permission the original job set ({@see \tool_capscheduler\local\reverse}).
 * Entries come from a run of the original and cannot be added, only
 * removed: single entries with the delete icon, several at once by
 * selecting them and using the bulk action in the sticky footer. Both ask
 * for confirmation in a modal dialogue, or on a confirmation page without
 * JavaScript. Every change deactivates the job, and a notice tells the
 * administrator if an active job was deactivated.
 *
 * Entries of an archived reverse job, and of every reverse job for users who
 * are no site administrators, are only listed, without selection and
 * actions, and requests to change them are rejected.
 *
 * Parameters:
 * - jobid: the reverse job (required)
 * - delete: a single entry to remove (optional), with confirm=1 after confirmation
 * - bulkaction, entryids[]: bulk action for the selected entries (optional, POST), with confirm=1 after confirmation
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\event\reverse_updated;
use tool_capscheduler\local\access;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\reverse;
use tool_capscheduler\local\rule;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$jobid = required_param('jobid', PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$bulkaction = optional_param('bulkaction', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$baseurl = new moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $jobid]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $baseurl);

$job = new job($jobid);
// Normal jobs have targets and rules.
if (!$job->is_reverse()) {
    redirect(new moodle_url('/admin/tool/capscheduler/targets.php', ['jobid' => $jobid]));
}
$wasenabled = (bool) $job->get('enabled');
$readonly = access::is_readonly($job);

$title = get_string('reverse_title', 'tool_capscheduler', format_string($job->get('name')));
$PAGE->set_title($title);
$PAGE->navbar->add($title);

// Archived jobs, and all jobs for users who are no site administrators, can only be viewed. The persistent
// rejects changes of archived jobs anyway, this stops the request earlier and says why.
if ($readonly && ($delete || $bulkaction !== '' || data_submitted())) {
    access::require_change($job);
}

$roles = role_get_names(null, ROLENAME_ALIAS, true);

// Remove a single entry. With confirm=1 (from the modal or the confirmation page) it is deleted,
// otherwise the confirmation page is shown (only used without JavaScript).
if ($delete) {
    $entry = reverse::get_record(['id' => $delete, 'jobid' => $jobid]);
    if (!$entry) {
        throw new moodle_exception('error_jobinvalid', 'tool_capscheduler');
    }
    if ($confirm && confirm_sesskey()) {
        $entry->delete();
        reverse_updated::create_for_job($jobid, ['deleted' => 1])->trigger();
        page_helper::redirect_after_change($baseurl, $jobid, $wasenabled, get_string('reverse_deleted', 'tool_capscheduler'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('reverse_deleteconfirm', 'tool_capscheduler', s($entry->get_label($roles))),
        new moodle_url($baseurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    die();
}

// Remove several entries (bulk action). With confirm=1 (set by bulk_delete.js after the modal, or sent by
// the confirmation page) they are deleted, otherwise the confirmation page is shown.
if ($bulkaction === 'delete' && data_submitted() && confirm_sesskey()) {
    $entryids = optional_param_array('entryids', [], PARAM_INT);
    if (!$entryids) {
        redirect($baseurl);
    }
    if ($confirm) {
        $count = reverse::delete_from_job($jobid, $entryids);
        if ($count) {
            reverse_updated::create_for_job($jobid, ['deleted' => $count])->trigger();
        }
        $message = get_string('reverse_bulkdeleted', 'tool_capscheduler', $count);
        page_helper::redirect_after_change($baseurl, $jobid, $wasenabled, $message);
    }

    // Confirmation page without JavaScript: list the selected entries and send them again with confirm=1.
    $labels = [];
    $params = ['bulkaction' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()];
    foreach (array_values($entryids) as $index => $entryid) {
        $entry = reverse::get_record(['id' => $entryid, 'jobid' => $jobid]);
        if ($entry) {
            $labels[] = s($entry->get_label($roles));
            $params['entryids[' . $index . ']'] = $entryid;
        }
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('reverse_bulkdeleteconfirm', 'tool_capscheduler', (object) ['count' => count($labels), 'jobs' => 0]) .
            html_writer::alist($labels),
        new single_button(new moodle_url($baseurl, $params), get_string('delete'), 'post'),
        $baseurl
    );
    echo $OUTPUT->footer();
    die();
}

if (!$readonly) {
    $PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
    $PAGE->requires->js_call_amd('tool_capscheduler/bulk_delete', 'init', [
        'tool-capscheduler-reverse-form',
        'reverse_bulkdeleteconfirm',
    ]);
    $PAGE->requires->js_call_amd('tool_capscheduler/bulk_actions', 'init', [
        'tool-capscheduler-reverse-form',
        'input[name="entryids[]"]',
        false,
    ]);
}

echo $OUTPUT->header();
echo page_helper::job_navigation($jobid, 'reverse_entries');
echo $OUTPUT->heading($title);
echo page_helper::reverse_note($job);
echo html_writer::tag('p', get_string('reverse_intro', 'tool_capscheduler'));
echo page_helper::archived_notice($job);

// Keyed by ID; depending on the Moodle version, get_records() returns a list.
$entries = [];
foreach (reverse::get_records(['jobid' => $jobid]) as $entry) {
    $entries[(int) $entry->get('id')] = $entry;
}
if (!$entries) {
    echo $OUTPUT->notification(get_string('reverse_none', 'tool_capscheduler'), 'info');
    echo $OUTPUT->footer();
    die();
}

// Sorted by course category or course, then role and capability, like the precheck.
$names = [];
foreach ($entries as $entryid => $entry) {
    $names[$entryid] = $entry->get_display_name() . "\t" . ($roles[$entry->get('roleid')] ?? '') .
        "\t" . $entry->get('capability');
}
core_collator::asort($names);

// Table: selection (not for read-only jobs), course category or course, role, capability, the permission
// the original set, the permission that is restored, actions (not for read-only jobs).
$permissions = rule::get_permission_names();
$togglegroup = 'tool-capscheduler-reverse';
$table = new html_table();
$table->attributes['class'] = 'generaltable tool-capscheduler-table';
$table->head = [
    get_string('targets', 'tool_capscheduler'),
    get_string('rule_role', 'tool_capscheduler'),
    get_string('rule_capability', 'tool_capscheduler'),
    get_string('reverse_expected', 'tool_capscheduler'),
    get_string('reverse_permission', 'tool_capscheduler'),
];
if (!$readonly) {
    array_unshift($table->head, html_writer::empty_tag('input', [
        'type' => 'checkbox',
        'class' => 'form-check-input',
        'aria-label' => get_string('selectall'),
        'data-action' => 'toggle',
        'data-toggle' => 'toggler',
        'data-togglegroup' => $togglegroup,
    ]));
    $table->head[] = get_string('actions');
    $table->colclasses = ['tool-capscheduler-col-select', '', '', '', '', '', 'tool-capscheduler-col-actions'];
}
$stripe = false;
foreach (array_keys($names) as $entryid) {
    $entry = $entries[$entryid];
    $label = $entry->get_label($roles);
    $cells = [
        page_helper::escape($entry->get_display_name()),
        s($roles[$entry->get('roleid')] ?? get_string('precheck_rolename_missing', 'tool_capscheduler', $entry->get('roleid'))),
        s($entry->get('capability')),
        $permissions[(int) $entry->get('expected')],
        html_writer::tag('strong', $permissions[(int) $entry->get('permission')]),
    ];
    if (!$readonly) {
        $confirmurl = new moodle_url($baseurl, ['delete' => $entryid]);
        $deleteurl = new moodle_url($confirmurl, ['confirm' => 1, 'sesskey' => sesskey()]);
        array_unshift($cells, html_writer::empty_tag('input', [
            'type' => 'checkbox',
            'class' => 'form-check-input',
            'name' => 'entryids[]',
            'value' => $entryid,
            'aria-label' => get_string('selectitem', 'core', $label),
            'data-action' => 'toggle',
            'data-toggle' => 'target',
            'data-togglegroup' => $togglegroup,
        ]));
        $cells[] = page_helper::delete_link($confirmurl, $deleteurl, 'reverse_deleteconfirm', $label);
    }
    $row = new html_table_row($cells);
    if ($stripe) {
        $row->attributes['class'] = 'tool-capscheduler-stripe';
    }
    $stripe = !$stripe;
    $table->data[] = $row;
}

if ($readonly) {
    echo html_writer::table($table);
    echo $OUTPUT->footer();
    die();
}

// The list is a form, so the selected entries are sent together with the bulk action in the sticky footer.
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $baseurl->out(false),
    'id' => 'tool-capscheduler-reverse-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 0]);
echo html_writer::table($table);

// Bulk action in the sticky footer, inside the form, so it also works without JavaScript; the footer is
// then shown below the list. With JavaScript, the button is enabled as soon as an entry is selected.
$content = html_writer::span(get_string('bulk_count', 'tool_capscheduler', 0), 'me-3', ['data-region' => 'count']) .
    html_writer::label(
        get_string('reverse_withselected', 'tool_capscheduler'),
        'tool-capscheduler-bulkaction',
        true,
        ['class' => 'me-2']
    ) .
    html_writer::select(
        ['delete' => get_string('delete')],
        'bulkaction',
        'delete',
        false,
        ['id' => 'tool-capscheduler-bulkaction', 'class' => 'form-select w-auto me-2']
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
echo $OUTPUT->footer();
