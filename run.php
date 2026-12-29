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
 * Run a job now, independent of its schedule.
 *
 * Opened from the menu of a job in the job list. The page shows the result
 * of the precheck first: with errors the job cannot run, warnings are shown
 * for a check. After confirming, the job runs ({@see \tool_capscheduler\local\executor})
 * and the job list shows the result. Inactive jobs can run as well,
 * archived jobs cannot.
 *
 * Parameters:
 * - id: the job (required)
 * - confirm: 1 to run the job (POST with sesskey)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\local\access;
use tool_capscheduler\local\executor;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\precheck;
use tool_capscheduler\local\run;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$url = new moodle_url('/admin/tool/capscheduler/run.php', ['id' => $id]);
$returnurl = new moodle_url('/admin/tool/capscheduler/index.php');
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);
// Running a job is only for site administrators, see access.
access::require_manage();

$job = new job($id);
$name = format_string($job->get('name'));
if ($job->get('archived')) {
    redirect($returnurl, get_string('error_jobarchived', 'tool_capscheduler'), null, notification::NOTIFY_ERROR);
}

// Run the job and show the result on the job list.
if (optional_param('confirm', 0, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
    // A job with many targets and rules can take a while; the PHP time limit must not stop it halfway.
    core_php_time_limit::raise();
    try {
        $run = executor::run($job, run::ORIGIN_MANUAL);
    } catch (moodle_exception $exception) {
        redirect($returnurl, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }
    $type = (int) $run->get('status') === run::STATUS_SUCCESS ? notification::NOTIFY_SUCCESS : notification::NOTIFY_ERROR;
    redirect($returnurl, $run->get_result_message(), null, $type);
}

$precheck = new precheck($job);
$haserrors = $precheck->has_errors();
$title = get_string('run_title', 'tool_capscheduler', $name);
$PAGE->set_title($title);
$PAGE->navbar->add($title);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

// Result of the precheck: errors block the run, warnings are shown for a check.
if ($haserrors) {
    $text = get_string('run_errors', 'tool_capscheduler');
    if ($precheck->get_job_errors()) {
        $text .= html_writer::alist($precheck->get_job_errors(), ['class' => 'mb-0 mt-2']);
    }
    echo $OUTPUT->notification($text, notification::NOTIFY_ERROR, false);
} else if ($precheck->has_warnings()) {
    echo $OUTPUT->notification(get_string('run_warnings', 'tool_capscheduler'), notification::NOTIFY_WARNING, false);
}
echo html_writer::tag('p', get_string('run_intro', 'tool_capscheduler'));
echo page_helper::bulk_table('run', [$job->get('id')])->html;

// Sticky footer: run (not with errors), show the precheck, cancel.
$buttonattributes = ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('job_run', 'tool_capscheduler')];
if ($haserrors) {
    $buttonattributes['disabled'] = 'disabled';
}
$content = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 1]) .
    html_writer::empty_tag('input', $buttonattributes) .
    html_writer::link(
        new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $job->get('id')]),
        get_string('precheck_show', 'tool_capscheduler'),
        ['class' => 'btn btn-secondary ms-2']
    ) .
    html_writer::link($returnurl, get_string('cancel'), ['class' => 'btn btn-secondary ms-2']);
$form = html_writer::tag('form', $content, [
    'method' => 'post',
    'action' => $url->out(false),
    'class' => 'd-flex align-items-center',
]);
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->render(new \core\output\sticky_footer($form, 'justify-content-start'));

echo $OUTPUT->footer();
