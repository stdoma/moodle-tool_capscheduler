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
 * History of a job: its runs and the single changes of a run.
 *
 * Without the parameter runid, the page lists the runs of the job, newest
 * first: start, duration, who or what started it, status and result. Every
 * run can be expanded to show its changes below it; they are loaded only
 * then (amd/src/expandable_rows.js, fragment run_changes in lib.php), so the
 * list stays fast also with many runs.
 *
 * With runid, the page shows all changes of that run, with paging. This is
 * the view without JavaScript (icon in the column "Actions") and for runs
 * with more changes than the expanded row shows.
 *
 * Runs that can be undone have an icon for it in the column "Actions"
 * (undo.php), only for site administrators. An undo run names the run it undid, an undone run when it was
 * undone.
 *
 * Archived jobs show their history as well, only for viewing.
 *
 * Parameters:
 * - jobid: the job (required)
 * - runid: a run of the job, to show all its changes (optional)
 * - page: page of the list (optional)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\local\access;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\run;
use tool_capscheduler\local\undo;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$jobid = required_param('jobid', PARAM_INT);
$runid = optional_param('runid', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$url = new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $jobid]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);

$job = new job($jobid);
$title = get_string('history_title', 'tool_capscheduler', format_string($job->get('name')));
$PAGE->set_title($title);
$PAGE->navbar->add($title);

// ---------------------------------------------------------------------------------------------------------------------
// All changes of one run.

if ($runid) {
    $run = run::get_record(['id' => $runid, 'jobid' => $jobid]);
    if (!$run) {
        throw new moodle_exception('invalidrecord', 'error', $url, run::TABLE);
    }

    echo $OUTPUT->header();
    echo page_helper::job_navigation($jobid, 'history');
    echo $OUTPUT->heading($title);
    echo page_helper::archived_notice($job);

    echo $OUTPUT->single_button($url, get_string('history_back', 'tool_capscheduler'), 'get');
    echo $OUTPUT->heading(get_string('history_run_title', 'tool_capscheduler', userdate($run->get('timestarted'))), 3);
    echo html_writer::alist([
        get_string('job_status', 'tool_capscheduler') . ': ' . $run->get_status_name(),
        get_string('history_col_trigger', 'tool_capscheduler') . ': ' . $run->get_trigger_name(),
        get_string('bulk_result', 'tool_capscheduler') . ': ' . $run->get_summary(),
    ]);
    echo page_helper::run_changes($run, $page * $perpage, $perpage);
    // No paging once the changes were deleted at the end of the retention period, only the note.
    echo $OUTPUT->paging_bar(
        $run->get('detailspurged') ? 0 : $run->get_change_count(),
        $page,
        $perpage,
        new moodle_url($url, ['runid' => $runid])
    );

    echo $OUTPUT->footer();
    die();
}

// ---------------------------------------------------------------------------------------------------------------------
// List of the runs.

// Expanding a run loads its changes only then, see the fragment run_changes in lib.php.
$PAGE->requires->js_call_amd('tool_capscheduler/expandable_rows', 'init', [context_system::instance()->id]);

echo $OUTPUT->header();
echo page_helper::job_navigation($jobid, 'history');
echo $OUTPUT->heading($title);
echo page_helper::archived_notice($job);

$total = run::count_records(['jobid' => $jobid]);
if (!$total) {
    echo $OUTPUT->notification(get_string('history_empty', 'tool_capscheduler'), notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    die();
}

$table = new html_table();
$table->attributes['class'] = 'generaltable tool-capscheduler-table tool-capscheduler-history';
$table->head = [
    get_string('history_col_started', 'tool_capscheduler'),
    get_string('history_col_duration', 'tool_capscheduler'),
    get_string('history_col_trigger', 'tool_capscheduler'),
    get_string('job_status', 'tool_capscheduler'),
    get_string('bulk_result', 'tool_capscheduler'),
    get_string('actions'),
];
$stripe = false;
// Newest first; the ID decides between runs of the same second, e.g. a run and its undo.
$runs = run::get_records_select('jobid = ?', [$jobid], 'timestarted DESC, id DESC', '*', $page * $perpage, $perpage);
foreach ($runs as $run) {
    $finished = $run->get('timefinished');
    $detailsid = 'tool-capscheduler-run-' . $run->get('id');

    // Button to expand the changes, in front of the start time. It is shown by JavaScript only;
    // without it, the icon in "Actions" opens the changes.
    $toggle = page_helper::details_toggle($detailsid, 'run_changes', $run->get('id'), 'history_toggle');

    // Undo: an undo run names the run it undid, an undone run when it was undone.
    $trigger = $run->get_trigger_name();
    $original = $run->get('revertofrunid') ? run::get_record(['id' => $run->get('revertofrunid')]) : null;
    if ($original) {
        $time = userdate($original->get('timestarted'), get_string('strftimedatetimeshort', 'core_langconfig'));
        $trigger .= html_writer::div(get_string('undo_of', 'tool_capscheduler', $time), 'small text-muted');
    }
    $summary = $run->get_summary();
    $undorun = undo::get_undo_run($run);
    if ($undorun) {
        $time = userdate($undorun->get('timestarted'), get_string('strftimedatetimeshort', 'core_langconfig'));
        $summary .= html_writer::div(get_string('undo_undone', 'tool_capscheduler', $time), 'small text-muted');
    }

    // Actions: all changes on a page of their own, and undo if the run can be undone (only for site administrators).
    $actions = $OUTPUT->action_icon(
        new moodle_url($url, ['runid' => $run->get('id')]),
        new pix_icon('t/preview', get_string('history_details', 'tool_capscheduler'))
    );
    if (access::can_manage() && undo::check($run) === null) {
        $actions .= $OUTPUT->action_icon(
            new moodle_url('/admin/tool/capscheduler/undo.php', ['runid' => $run->get('id')]),
            new pix_icon('undo', get_string('undo_this', 'tool_capscheduler'), 'tool_capscheduler')
        );
    }

    $row = new html_table_row([
        $toggle . userdate($run->get('timestarted'), get_string('strftimedatetimeshort', 'core_langconfig')),
        $finished ? format_time(max(1, $finished - $run->get('timestarted'))) : '–',
        $trigger,
        html_writer::span($run->get_status_name(), $run->has_failed() ? 'text-danger fw-bold' : ''),
        $summary,
        $actions,
    ]);

    if ($stripe) {
        $row->attributes['class'] = 'tool-capscheduler-stripe';
    }
    // Row for the changes, hidden until the run is expanded. It has the stripe of its run.
    $details = page_helper::details_row($detailsid, count($table->head), $stripe);
    $stripe = !$stripe;
    $table->data[] = $row;
    $table->data[] = $details;
}
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);

echo $OUTPUT->footer();
