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
 * Create or edit a job of the capability scheduler.
 *
 * Without the parameter id a new job is created, with id the existing job is
 * edited. A new job is always inactive, and every change of an existing job
 * deactivates it (see the job persistent); a notice tells the administrator
 * if an active job was deactivated by the change.
 *
 * Archived jobs, and all jobs for users who are no site administrators, open
 * read-only ({@see \tool_capscheduler\local\access}). Only site
 * administrators can create jobs.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\event\job_created;
use tool_capscheduler\event\job_updated;
use tool_capscheduler\event\schedule_updated;
use tool_capscheduler\form\job_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);

$pageurl = new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $id]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $pageurl);

$job = $id ? new job($id) : null;
if (!$job) {
    access::require_manage();
}
$wasenabled = $job && $job->get('enabled');
$readonly = access::is_readonly($job);
$returnurl = page_helper::job_list_url($job);

$form = new job_form($pageurl, ['persistent' => $job]);

// A new job gets the folder of the folder filter of the job list as default, see index.php.
$folderid = optional_param('folderid', 0, PARAM_INT);
if (!$job && $folderid > 0 && folder::record_exists($folderid)) {
    $form->set_data(['folderid' => $folderid]);
}

if ($form->is_cancelled()) {
    redirect($returnurl);
}

if (!$readonly && ($data = $form->get_data())) {
    $before = $job ? $job->to_record() : null;
    $runtimesbefore = $job ? $job->get_runtimes() : [];
    $recipientsbefore = $job ? $job->get_recipient_ids() : [];
    if ($job) {
        // Existing job: apply the changes, before_update() decides about deactivation.
        $job->from_record($data);
        $job->update();
    } else {
        // New job: before_create() makes sure it starts inactive.
        $job = new job(0, $data);
        $job->create();
    }
    // The fixed run times and the recipients are stored in their own tables; a change deactivates the job.
    $job->set_runtimes($data->runtimes ?? []);
    $job->set_recipients($data->recipients ?? []);

    // Log what was saved: a new job, or the changes of the schedule and of the other settings separately.
    // The folder is logged as a change as well, although it does not deactivate the job.
    if (!$before) {
        job_created::create_for_job($job->get('id'))->trigger();
    } else {
        $fields = job::get_changed_fields($before, $job->to_record(), array_diff(job::RUNTIME_FIELDS, ['folderid']));
        if (array_intersect($fields, job::SCHEDULE_FIELDS) || $runtimesbefore !== $job->get_runtimes()) {
            schedule_updated::create_for_job($job->get('id'))->trigger();
        }
        $fields = array_values(array_diff($fields, job::SCHEDULE_FIELDS));
        if ($recipientsbefore !== $job->get_recipient_ids()) {
            $fields[] = 'recipients';
        }
        if ($fields) {
            job_updated::create_for_job($job->get('id'), ['fields' => $fields])->trigger();
        }
    }

    // Save stays on the form, "Save and return" goes back to the job list.
    $target = optional_param('saveandreturn', '', PARAM_RAW) !== ''
        ? $returnurl
        : new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $job->get('id')]);
    page_helper::redirect_after_change(
        $target,
        $job->get('id'),
        $wasenabled,
        get_string('job_saved', 'tool_capscheduler', format_string($job->get('name')))
    );
}

$title = get_string($readonly ? 'job_view' : ($id ? 'job_edit' : 'job_add'), 'tool_capscheduler');
$PAGE->set_title($title);
$PAGE->navbar->add($title);
$PAGE->requires->js_call_amd('tool_capscheduler/runtimes', 'init');

echo $OUTPUT->header();
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->heading($title);
echo page_helper::archived_notice($job);
$form->display();
echo $OUTPUT->footer();
