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
 * Undo a run: set the permissions it changed back to their old values.
 *
 * Opened from the history of a job. The page lists the permissions the run
 * changed: those that are set back, and those that are skipped because they
 * were changed since the run or no longer exist (see
 * {@see \tool_capscheduler\local\undo}). After confirming, the run is undone
 * and the history shows the result.
 *
 * Parameters:
 * - runid: the run to undo (required)
 * - page: page of the list (optional)
 * - confirm: 1 to undo the run (POST with sesskey)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\local\access;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\run;
use tool_capscheduler\local\undo;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$runid = required_param('runid', PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$url = new moodle_url('/admin/tool/capscheduler/undo.php', ['runid' => $runid]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);
// Undoing a run is only for site administrators, see access.
access::require_manage();

$run = new run($runid);
$returnurl = new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $run->get('jobid')]);

$reason = undo::check($run);
if ($reason !== null) {
    redirect($returnurl, get_string('undo_blocked', 'tool_capscheduler', $reason), null, notification::NOTIFY_ERROR);
}

// Undo the run and show the result in the history.
if (optional_param('confirm', 0, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
    // Undoing a large run can take a while; the PHP time limit must not stop it halfway.
    core_php_time_limit::raise();
    try {
        $undorun = undo::execute($run);
    } catch (moodle_exception $exception) {
        redirect($returnurl, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }
    $type = (int) $undorun->get('status') === run::STATUS_SUCCESS ? notification::NOTIFY_SUCCESS : notification::NOTIFY_ERROR;
    redirect($returnurl, $undorun->get_result_message(), null, $type);
}

$items = undo::get_items($run);
$reset = count(array_filter($items, fn(stdClass $item): bool => $item->status === undo::ITEM_OK));
$title = get_string('undo_title', 'tool_capscheduler', (object) [
    'name' => format_string($run->get('jobname')),
    'time' => userdate($run->get('timestarted'), get_string('strftimedatetimeshort', 'core_langconfig')),
]);
$PAGE->set_title($title);
$PAGE->navbar->add($title);

echo $OUTPUT->header();
echo page_helper::job_navigation($run->get('jobid'), 'history');
echo $OUTPUT->heading($title);

// Skipped permissions are shown for a check; if nothing is left, undoing is not possible.
if (!$reset) {
    echo $OUTPUT->notification(get_string('undo_nothing', 'tool_capscheduler'), notification::NOTIFY_ERROR, false);
} else if ($reset < count($items)) {
    $skipped = count($items) - $reset;
    echo $OUTPUT->notification(get_string('undo_skipped', 'tool_capscheduler', $skipped), notification::NOTIFY_WARNING, false);
}
echo html_writer::tag('p', get_string('undo_intro', 'tool_capscheduler'));
echo page_helper::undo_items(array_slice($items, $page * $perpage, $perpage));
echo $OUTPUT->paging_bar(count($items), $page, $perpage, $url);

// Sticky footer: undo (not if nothing can be set back), cancel.
$buttonattributes = ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('undo_action', 'tool_capscheduler')];
if (!$reset) {
    $buttonattributes['disabled'] = 'disabled';
}
$content = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 1]) .
    html_writer::empty_tag('input', $buttonattributes) .
    html_writer::link($returnurl, get_string('cancel'), ['class' => 'btn btn-secondary ms-2']);
$form = html_writer::tag('form', $content, [
    'method' => 'post',
    'action' => $url->out(false),
    'class' => 'd-flex align-items-center',
]);
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->render(new \core\output\sticky_footer($form, 'justify-content-start'));

echo $OUTPUT->footer();
