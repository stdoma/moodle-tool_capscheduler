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
 * Targets of a job of the capability scheduler.
 *
 * Shows two tabs, one with a form to add several targets (course categories
 * or courses) at once, one with a form to add a pattern
 * ({@see \tool_capscheduler\local\pattern}); only one form is shown at a
 * time, so the list stays close to the top. Below them, one table shows all
 * targets and patterns of the job, each group under a heading row; patterns
 * show what they find at the moment. Single targets or
 * patterns are removed with their delete icon, several at once (also mixed)
 * by selecting them and using the bulk action in the sticky footer. Both ask
 * for confirmation in a modal dialogue, or on a confirmation page without
 * JavaScript. Every change deactivates the job, and a notice tells the
 * administrator if an active job was deactivated.
 *
 * Targets and patterns of an archived job, and of every job for users who
 * are no site administrators, are only listed: there are no forms, no
 * selection and no delete icons, and requests to change them are rejected.
 *
 * Parameters:
 * - jobid: the job (required)
 * - add: the tab with the form to show, "targets" (default) or "pattern" (optional)
 * - delete: a single target to remove (optional), with confirm=1 after confirmation
 * - deletepattern: a pattern to remove (optional), with confirm=1 after confirmation
 * - bulkaction, targetids[], patternids[]: bulk action for the selected targets and patterns (optional, POST),
 *   with confirm=1 after confirmation
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\event\targets_updated;
use tool_capscheduler\form\pattern_form;
use tool_capscheduler\form\target_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\pattern;
use tool_capscheduler\local\target;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$jobid = required_param('jobid', PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$deletepattern = optional_param('deletepattern', 0, PARAM_INT);
$bulkaction = optional_param('bulkaction', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$add = optional_param('add', 'targets', PARAM_ALPHA) === 'pattern' ? 'pattern' : 'targets';

$baseurl = new moodle_url('/admin/tool/capscheduler/targets.php', ['jobid' => $jobid]);
// The tab with the form to add a pattern; the form is sent to it, so errors are shown on it.
$patternurl = new moodle_url($baseurl, ['add' => 'pattern']);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $baseurl);

$job = new job($jobid);
// Reverse jobs have entries instead of targets and rules.
if ($job->is_reverse()) {
    redirect(new moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $jobid]));
}
$wasenabled = (bool) $job->get('enabled');
$readonly = access::is_readonly($job);

$title = get_string('targets_title', 'tool_capscheduler', format_string($job->get('name')));
$PAGE->set_title($title);
$PAGE->navbar->add($title);

// Archived jobs, and all jobs for users who are no site administrators, can only be viewed. The persistents
// reject changes of archived jobs anyway, this stops the request earlier and says why.
if ($readonly && ($delete || $deletepattern || $bulkaction !== '' || data_submitted())) {
    access::require_change($job);
}

// Remove a single target. With confirm=1 (from the modal or the confirmation page) it is deleted,
// otherwise the confirmation page is shown (only used without JavaScript).
if ($delete) {
    $target = new target($delete);
    if ((int) $target->get('jobid') !== $jobid) {
        throw new moodle_exception('error_jobinvalid', 'tool_capscheduler');
    }
    if ($confirm && confirm_sesskey()) {
        $target->delete();
        targets_updated::create_for_job($jobid, ['added' => 0, 'deleted' => 1])->trigger();
        page_helper::redirect_after_change($baseurl, $jobid, $wasenabled, get_string('target_deleted', 'tool_capscheduler'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('target_deleteconfirm', 'tool_capscheduler', $target->get_display_name()),
        new moodle_url($baseurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    die();
}

// Remove a pattern, like a single target: with confirm=1 it is deleted, otherwise the confirmation page is shown.
if ($deletepattern) {
    $pattern = pattern::get_record(['id' => $deletepattern, 'jobid' => $jobid]);
    if (!$pattern) {
        throw new moodle_exception('error_jobinvalid', 'tool_capscheduler');
    }
    if ($confirm && confirm_sesskey()) {
        $pattern->delete();
        targets_updated::create_for_job($jobid, ['added' => 0, 'deleted' => 1])->trigger();
        page_helper::redirect_after_change($baseurl, $jobid, $wasenabled, get_string('pattern_deleted', 'tool_capscheduler'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('pattern_deleteconfirm', 'tool_capscheduler', s($pattern->get_label())),
        new moodle_url($baseurl, ['deletepattern' => $deletepattern, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    die();
}

// Remove several targets and patterns (bulk action). With confirm=1 (set by bulk_delete.js after the modal, or
// sent by the confirmation page) they are deleted, otherwise the confirmation page is shown.
if ($bulkaction === 'delete' && data_submitted() && confirm_sesskey()) {
    $targetids = optional_param_array('targetids', [], PARAM_INT);
    $patternids = optional_param_array('patternids', [], PARAM_INT);
    if (!$targetids && !$patternids) {
        redirect($baseurl);
    }
    if ($confirm) {
        $transaction = $DB->start_delegated_transaction();
        $count = target::delete_from_job($jobid, $targetids) + pattern::delete_from_job($jobid, $patternids);
        $transaction->allow_commit();
        if ($count) {
            targets_updated::create_for_job($jobid, ['added' => 0, 'deleted' => $count])->trigger();
        }
        $message = get_string('target_bulkdeleted', 'tool_capscheduler', $count);
        page_helper::redirect_after_change($baseurl, $jobid, $wasenabled, $message);
    }

    // Confirmation page without JavaScript: list the selected targets and patterns and send them again with confirm=1.
    $names = [];
    $params = ['bulkaction' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()];
    foreach (array_values($targetids) as $index => $targetid) {
        $target = target::get_record(['id' => $targetid, 'jobid' => $jobid]);
        if ($target) {
            $names[] = page_helper::escape($target->get_display_name());
            $params['targetids[' . $index . ']'] = $targetid;
        }
    }
    foreach (array_values($patternids) as $index => $patternid) {
        $pattern = pattern::get_record(['id' => $patternid, 'jobid' => $jobid]);
        if ($pattern) {
            $names[] = s(get_string('pattern_short', 'tool_capscheduler', $pattern->get_label()));
            $params['patternids[' . $index . ']'] = $patternid;
        }
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('target_bulkdeleteconfirm', 'tool_capscheduler', (object) ['count' => count($names), 'jobs' => 0]) .
            html_writer::alist($names),
        new single_button(new moodle_url($baseurl, $params), get_string('delete'), 'post'),
        $baseurl
    );
    echo $OUTPUT->footer();
    die();
}

// Add targets (not for read-only jobs).
if (!$readonly) {
    $form = new target_form($baseurl, ['job' => $job]);
    if ($form->get_data()) {
        $count = target::add_to_job($jobid, $form->get_contextids());
        if ($count) {
            targets_updated::create_for_job($jobid, ['added' => $count, 'deleted' => 0])->trigger();
        }
        page_helper::redirect_after_change($baseurl, $jobid, $wasenabled, get_string('target_added', 'tool_capscheduler', $count));
    }

    // Add a pattern. The form checks it with the rules of the persistent, so saving cannot fail here.
    // Afterwards the tab of the patterns stays open, so further patterns can be added right away.
    $patternform = new pattern_form($patternurl, ['job' => $job]);
    if ($pattern = $patternform->get_pattern()) {
        $pattern->create();
        targets_updated::create_for_job($jobid, ['added' => 1, 'deleted' => 0])->trigger();
        page_helper::redirect_after_change($patternurl, $jobid, $wasenabled, get_string('pattern_added', 'tool_capscheduler'));
    }

    $PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
    $PAGE->requires->js_call_amd('tool_capscheduler/bulk_delete', 'init', [
        'tool-capscheduler-targets-form',
        'target_bulkdeleteconfirm',
    ]);
    $PAGE->requires->js_call_amd('tool_capscheduler/bulk_actions', 'init', [
        'tool-capscheduler-targets-form',
        'input[name="targetids[]"], input[name="patternids[]"]',
        false,
    ]);
}

echo $OUTPUT->header();
echo page_helper::job_navigation($jobid, 'targets');
echo $OUTPUT->heading($title);
echo page_helper::archived_notice($job);

// Forms to add targets and patterns, above the list, so new ones can be added without scrolling. The tabs are
// links, like the tabs of the job list, so they work without JavaScript; only the form of the open tab is shown.
if (!$readonly) {
    echo $OUTPUT->tabtree([
        new tabobject('targets', $baseurl, get_string('target_add', 'tool_capscheduler')),
        new tabobject('pattern', $patternurl, get_string('pattern_add', 'tool_capscheduler')),
    ], $add);
    if ($add === 'pattern') {
        echo html_writer::tag('p', get_string('pattern_intro', 'tool_capscheduler'));
        echo html_writer::div($patternform->render(), 'mb-5');
    } else {
        echo html_writer::div($form->render(), 'mb-5');
    }
}

// List of the targets and patterns of the job, in one table with a heading row per group.
echo $OUTPUT->heading(get_string('targets_list', 'tool_capscheduler'), 3);
$targets = target::get_records(['jobid' => $jobid]);
$patterns = pattern::get_records(['jobid' => $jobid], 'id');
if (!$targets && !$patterns) {
    echo $OUTPUT->notification(get_string('target_none', 'tool_capscheduler'), 'info');
    echo $OUTPUT->footer();
    die();
}

// Targets, sorted by name.
$names = [];
$idnumberpaths = [];
foreach ($targets as $item) {
    $names[$item->get('id')] = $item->get_display_name();
    $idnumberpaths[$item->get('id')] = $item->get_idnumber_path();
}
core_collator::asort($names);

// Checkboxes use the Moodle module core/checkbox-toggleall: the checkbox in the heading selects all rows,
// targets and patterns. The bulk action in the sticky footer is enabled while at least one row is selected
// (amd/src/bulk_actions.js). Read-only jobs get neither the selection nor the actions.
$togglegroup = 'tool-capscheduler-targets';
$columns = $readonly ? 1 : 3;
$table = new html_table();
$table->attributes['class'] = 'generaltable tool-capscheduler-table';
$table->head = [get_string('targets', 'tool_capscheduler')];
if (!$readonly) {
    $table->colclasses = ['tool-capscheduler-col-select', '', 'tool-capscheduler-col-actions'];
    $table->head = [
        html_writer::empty_tag('input', [
            'type' => 'checkbox',
            'class' => 'form-check-input',
            'aria-label' => get_string('selectall'),
            'data-action' => 'toggle',
            'data-toggle' => 'toggler',
            'data-togglegroup' => $togglegroup,
        ]),
        get_string('targets', 'tool_capscheduler'),
        get_string('actions'),
    ];
}

// Builds a row of the table: selection, content and delete icon, or only the content when read-only.
// $content is the HTML of the target or pattern, $name its plain text name (label of the checkbox and the
// confirmation), $field the name of the checkbox field (targetids or patternids), $confirmurl the confirmation
// page of the delete icon, $confirmkey the key of the confirmation text, $stripe the light background.
$buildrow = function (
    string $content,
    string $name,
    string $field,
    int $id,
    moodle_url $confirmurl,
    string $confirmkey,
    bool $stripe
) use (
    $readonly,
    $togglegroup
): html_table_row {
    $cells = [$content];
    if (!$readonly) {
        array_unshift($cells, html_writer::empty_tag('input', [
            'type' => 'checkbox',
            'class' => 'form-check-input',
            'name' => $field . '[]',
            'value' => $id,
            'aria-label' => get_string('selectitem', 'core', $name),
            'data-action' => 'toggle',
            'data-toggle' => 'target',
            'data-togglegroup' => $togglegroup,
        ]));
        $deleteurl = new moodle_url($confirmurl, ['confirm' => 1, 'sesskey' => sesskey()]);
        $cells[] = page_helper::delete_link($confirmurl, $deleteurl, $confirmkey, $name);
    }
    $row = new html_table_row($cells);
    if ($stripe) {
        $row->attributes['class'] = 'tool-capscheduler-stripe';
    }
    return $row;
};

// Builds the heading row of a group, over the whole width of the table.
$buildgroup = function (string $text) use ($columns): html_table_row {
    $cell = new html_table_cell(s($text));
    $cell->colspan = $columns;
    $row = new html_table_row([$cell]);
    $row->attributes['class'] = 'tool-capscheduler-group';
    return $row;
};

// Group 1: the course categories or courses the job contains directly. The stripes start again in every group.
if ($names) {
    $coursecat = ((int) $job->get('targetlevel') === CONTEXT_COURSECAT);
    $table->data[] = $buildgroup(get_string($coursecat ? 'target_categories' : 'target_courses', 'tool_capscheduler'));
    $stripe = false;
    foreach ($names as $targetid => $name) {
        $table->data[] = $buildrow(
            page_helper::target_name($name, $idnumberpaths[$targetid]),
            $name,
            'targetids',
            $targetid,
            new moodle_url($baseurl, ['delete' => $targetid]),
            'target_deleteconfirm',
            $stripe
        );
        $stripe = !$stripe;
    }
}

// Group 2: the patterns, in the order they were added, each with what it finds at the moment.
if ($patterns) {
    $table->data[] = $buildgroup(get_string('patterns', 'tool_capscheduler'));
    $precheckurl = new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $jobid]);
    $stripe = false;
    foreach ($patterns as $pattern) {
        $label = $pattern->get_label();
        $found = $pattern->get_target_names();
        if ($found) {
            $count = page_helper::count_with_list(count($found), $found, $precheckurl);
            $matches = html_writer::div(get_string('pattern_matches', 'tool_capscheduler') . ': ' . $count, 'small text-muted');
        } else {
            $matches = html_writer::div(get_string('pattern_nomatch', 'tool_capscheduler'), 'small text-warning');
        }
        $table->data[] = $buildrow(
            s($label) . $matches,
            $label,
            'patternids',
            (int) $pattern->get('id'),
            new moodle_url($baseurl, ['deletepattern' => $pattern->get('id')]),
            'pattern_deleteconfirm',
            $stripe
        );
        $stripe = !$stripe;
    }
}

if ($readonly) {
    echo html_writer::table($table);
    echo $OUTPUT->footer();
    die();
}

// The list is a form, so the selected targets and patterns are sent together with the bulk action in the
// sticky footer.
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $baseurl->out(false),
    'id' => 'tool-capscheduler-targets-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 0]);
echo html_writer::table($table);

// Bulk action in the sticky footer, inside the form, so it also works without JavaScript; the footer is
// then shown below the list. With JavaScript, the button is enabled as soon as a row is selected.
$content = html_writer::span(get_string('bulk_count', 'tool_capscheduler', 0), 'me-3', ['data-region' => 'count']) .
    html_writer::label(
        get_string('target_withselected', 'tool_capscheduler'),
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
