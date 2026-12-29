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
 * Precheck of a job: before/after table with errors and warnings, and activation.
 *
 * Shows for every combination of target and rule the current value, the new
 * value, the affected course categories and courses and the result of the
 * checks (see {@see \tool_capscheduler\local\precheck}). A summary above the
 * table tells whether the job can run. If the job has patterns, a list
 * shows which course categories or courses they find at the moment.
 *
 * A filter above the table shows only some results. By default it shows the
 * errors and warnings if there are any, so the administrator sees at once
 * what needs attention. "Check again" runs the precheck again, e.g. after
 * changes in another browser tab.
 *
 * Inactive jobs are activated here: the sticky footer offers "Activate",
 * which is disabled while there are errors. On activation the precheck runs
 * once more on the server, so changes since the page was loaded are taken
 * into account.
 *
 * Parameters:
 * - jobid: the job (required)
 * - show: filter, one of problems, all, error, warning, unchanged, ok (optional)
 * - activate: 1 to activate the job (POST with sesskey)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\local\access;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\precheck;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$jobid = required_param('jobid', PARAM_INT);
$show = optional_param('show', '', PARAM_ALPHA);

$url = new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $jobid]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);

$job = new job($jobid);

// Activate the job (only site administrators). The precheck runs again, so changes since the page was
// loaded are taken into account.
if (optional_param('activate', 0, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
    access::require_change($job);
    if (!$job->can_activate()) {
        redirect($url, get_string('job_activate_requirements', 'tool_capscheduler'), null, notification::NOTIFY_ERROR);
    }
    if ((new precheck($job))->has_errors()) {
        redirect($url, get_string('precheck_activate_blocked', 'tool_capscheduler'), null, notification::NOTIFY_ERROR);
    }
    $job->activate();
    redirect(
        page_helper::job_list_url($job),
        get_string('job_activated', 'tool_capscheduler', format_string($job->get('name'))),
        null,
        notification::NOTIFY_SUCCESS
    );
}

$precheck = new precheck($job);

$title = get_string('precheck_title', 'tool_capscheduler', format_string($job->get('name')));
$PAGE->set_title($title);
$PAGE->navbar->add($title);

echo $OUTPUT->header();
echo page_helper::noscript_sticky_footer();
echo page_helper::job_navigation($jobid, 'precheck');
echo $OUTPUT->heading($title);
echo page_helper::archived_notice($job);
echo html_writer::tag('p', get_string('precheck_intro', 'tool_capscheduler'));

// Summary: can the job run?
$status = $precheck->get_status();
if ($status === precheck::STATUS_ERROR) {
    $summary = get_string('precheck_summary_error', 'tool_capscheduler');
    if ($precheck->get_job_errors()) {
        $summary .= html_writer::alist($precheck->get_job_errors(), ['class' => 'mb-0 mt-2']);
    }
    echo $OUTPUT->notification($summary, 'error', false);
} else if ($status === precheck::STATUS_WARNING) {
    echo $OUTPUT->notification(get_string('precheck_summary_warning', 'tool_capscheduler'), 'warning', false);
} else {
    echo $OUTPUT->notification(get_string('precheck_summary_ok', 'tool_capscheduler'), 'success', false);
}

// What the patterns of the job find at the moment.
echo page_helper::precheck_patterns($precheck);

$items = $precheck->get_items();

// Filter by result. Default: only errors and warnings if there are any, otherwise all.
$filters = [
    'problems' => [precheck::STATUS_ERROR, precheck::STATUS_WARNING],
    'all' => null,
    'error' => [precheck::STATUS_ERROR],
    'warning' => [precheck::STATUS_WARNING],
    'unchanged' => [precheck::STATUS_UNCHANGED],
    'ok' => [precheck::STATUS_OK],
];
$counts = [];
foreach ($filters as $key => $statuses) {
    $counts[$key] = count(array_filter($items, fn($item) => $statuses === null || in_array($item->status, $statuses, true)));
}
if (!array_key_exists($show, $filters)) {
    $show = $counts['problems'] ? 'problems' : 'all';
}

// Toolbar: filter (only if there is something to filter) and "Check again".
$toolbar = '';
if ($items) {
    $options = [];
    foreach ($filters as $key => $statuses) {
        $options[$key] = get_string('precheck_filter_' . $key, 'tool_capscheduler') . ' (' . $counts[$key] . ')';
    }
    $toolbar .= $OUTPUT->single_select($url, 'show', $options, $show, null, null, [
        'label' => get_string('precheck_filter', 'tool_capscheduler'),
    ]);
}
$toolbar .= $OUTPUT->single_button(
    new moodle_url($url, ['show' => $show]),
    get_string('precheck_reload', 'tool_capscheduler'),
    'get'
);
echo html_writer::div($toolbar, 'd-flex flex-wrap align-items-center gap-3 mb-3');

// Table of the items that match the filter, or a note if none does.
if ($items) {
    $statuses = $filters[$show];
    $items = array_filter($items, fn($item) => $statuses === null || in_array($item->status, $statuses, true));
    if ($items) {
        echo page_helper::precheck_table($precheck, $items);
    } else {
        echo $OUTPUT->notification(get_string('precheck_filter_none', 'tool_capscheduler'), 'info', false);
    }
}

// Activation in the sticky footer, for inactive jobs that are not archived, only for site administrators.
// With errors the button is disabled and a hint says why.
if (!$job->get('enabled') && !access::is_readonly($job)) {
    $haserrors = $precheck->has_errors();
    $canactivate = $job->can_activate();
    $buttonattributes = [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('job_activate', 'tool_capscheduler'),
    ];
    if ($haserrors || !$canactivate) {
        $buttonattributes['disabled'] = 'disabled';
    }
    $content = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'activate', 'value' => 1]) .
        html_writer::empty_tag('input', $buttonattributes) .
        html_writer::link(page_helper::job_list_url($job), get_string('cancel'), ['class' => 'btn btn-secondary ms-2']);
    if ($haserrors) {
        $content .= html_writer::span(get_string('precheck_activate_blocked', 'tool_capscheduler'), 'ms-3 text-danger');
    } else if (!$canactivate) {
        $content .= html_writer::span(get_string('job_activate_requirements', 'tool_capscheduler'), 'ms-3 text-danger');
    }
    $form = html_writer::tag('form', $content, [
        'method' => 'post',
        'action' => $url->out(false),
        'id' => 'activate',
        'class' => 'd-flex align-items-center',
    ]);
    echo $OUTPUT->render(new \core\output\sticky_footer($form, 'justify-content-start'));
}

echo $OUTPUT->footer();
