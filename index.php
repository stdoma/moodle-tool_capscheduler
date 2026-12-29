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
 * Job list of the capability scheduler.
 *
 * Two tabs: "Jobs" shows the current jobs, "Archive" the archived ones. Both
 * use the system report {@see \tool_capscheduler\reportbuilder\local\systemreports\jobs}.
 * The buttons to add a job and to manage the folders are only shown on the
 * tab "Jobs". The sticky footer offers actions on several selected jobs,
 * see bulk.php.
 *
 * Users who are no site administrators can only view the jobs and export
 * them: the buttons are hidden, and the report only offers icons to view
 * them, see {@see \tool_capscheduler\local\access}.
 *
 * Parameters:
 * - archived: 1 for the archive tab (optional)
 * - folder: set the folder filter of the report to this folder, -1 for no folder (optional)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\user_filter_manager;
use core_reportbuilder\system_report_factory;
use tool_capscheduler\local\access;
use tool_capscheduler\local\bulk;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\precheck;
use tool_capscheduler\reportbuilder\local\systemreports\jobs;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$archived = optional_param('archived', 0, PARAM_BOOL);
$folder = optional_param('folder', null, PARAM_INT);

$url = new moodle_url('/admin/tool/capscheduler/index.php', $archived ? ['archived' => 1] : []);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);

// Actions from the icons of the report. Activating, deactivating, duplicating, archiving and deleting need a confirmation:
// with confirm=1 (from the modal or the confirmation page) the action is carried out, otherwise the
// confirmation page is shown (only used without JavaScript).
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    access::require_manage();
    $confirm = optional_param('confirm', 0, PARAM_BOOL);
    $job = new job(required_param('id', PARAM_INT));
    $confirmkeys = [
        'activate' => 'job_activateconfirm',
        'deactivate' => 'job_deactivateconfirm',
        'duplicate' => 'job_duplicateconfirm',
        'archive' => 'job_archiveconfirm',
        'delete' => 'job_deleteconfirm',
    ];

    if (isset($confirmkeys[$action]) && !$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('jobs', 'tool_capscheduler'));
        echo $OUTPUT->confirm(
            get_string($confirmkeys[$action], 'tool_capscheduler', format_string($job->get('name'))),
            new moodle_url($url, ['action' => $action, 'id' => $job->get('id'), 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        die();
    }

    require_sesskey();
    switch ($action) {
        case 'activate':
            if (!$job->can_activate()) {
                redirect(
                    $url,
                    get_string('job_activate_requirements', 'tool_capscheduler'),
                    null,
                    \core\output\notification::NOTIFY_ERROR
                );
            }
            // The precheck runs first. Errors block the activation, warnings need a second confirmation.
            $precheck = new precheck($job);
            $force = optional_param('force', 0, PARAM_BOOL);
            if ($precheck->has_errors() || ($precheck->has_warnings() && !$force)) {
                $haserrors = $precheck->has_errors();
                echo $OUTPUT->header();
                echo $OUTPUT->heading(
                    get_string('precheck_activate_title', 'tool_capscheduler', format_string($job->get('name')))
                );
                $text = get_string($haserrors ? 'precheck_activate_errors' : 'precheck_activate_warnings', 'tool_capscheduler');
                if ($precheck->get_job_errors()) {
                    $text .= html_writer::alist($precheck->get_job_errors(), ['class' => 'mb-0 mt-2']);
                }
                echo $OUTPUT->notification($text, $haserrors ? 'error' : 'warning', false);
                echo page_helper::precheck_counts($precheck);

                // Buttons: activate anyway (only without errors), show the precheck, cancel.
                $buttons = '';
                if (!$haserrors) {
                    $buttons .= $OUTPUT->single_button(
                        new moodle_url($url, [
                            'action' => 'activate',
                            'id' => $job->get('id'),
                            'confirm' => 1,
                            'force' => 1,
                            'sesskey' => sesskey(),
                        ]),
                        get_string('precheck_activate_anyway', 'tool_capscheduler'),
                        'post',
                        ['type' => \core\output\single_button::BUTTON_PRIMARY]
                    );
                }
                $buttons .= $OUTPUT->single_button(
                    new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $job->get('id')]),
                    get_string('precheck_show', 'tool_capscheduler'),
                    'get'
                );
                $buttons .= $OUTPUT->single_button($url, get_string('cancel'), 'get');
                echo html_writer::div($buttons, 'd-flex flex-wrap gap-2 mt-3');
                echo $OUTPUT->footer();
                die();
            }
            $job->activate();
            $message = get_string('job_activated', 'tool_capscheduler', format_string($job->get('name')));
            break;
        case 'deactivate':
            job::deactivate($job->get('id'), true);
            $message = get_string('job_deactivatedmanually', 'tool_capscheduler', format_string($job->get('name')));
            break;
        case 'duplicate':
            // The copy opens in the edit form, so name and schedule can be adapted right away.
            $copy = $job->duplicate();
            redirect(
                new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $copy->get('id')]),
                get_string('job_duplicated', 'tool_capscheduler', format_string($job->get('name'))),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
            break;
        case 'archive':
            $job->archive();
            $message = get_string('job_archived', 'tool_capscheduler', format_string($job->get('name')));
            break;
        case 'restore':
            $job->restore();
            $message = get_string('job_restored', 'tool_capscheduler', format_string($job->get('name')));
            break;
        case 'delete':
            // Remember the name, the job no longer exists afterwards.
            $name = format_string($job->get('name'));
            $job->delete();
            $message = get_string('job_deleted', 'tool_capscheduler', $name);
            break;
        default:
            redirect($url);
    }
    redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

// The job list. The area keeps the filters of both tabs apart.
$report = system_report_factory::create(
    jobs::class,
    context_system::instance(),
    'tool_capscheduler',
    $archived ? 'archive' : 'jobs',
    0,
    ['archived' => (int) $archived]
);
$reportid = $report->get_report_persistent()->get('id');

// A click on a folder name sets the folder filter of the report, like choosing it in the filter.
// The other filters are kept.
if ($folder !== null) {
    $values = user_filter_manager::get($reportid);
    $values['job:folder_operator'] = select::EQUAL_TO;
    $values['job:folder_value'] = $folder;
    user_filter_manager::set($reportid, $values);
    redirect($url);
}

// Folder of the current folder filter, preselected when a new job is added. If the folder was deleted
// in the meantime, only the folder filter is reset, so the list does not stay empty without a visible reason.
$filters = user_filter_manager::get($reportid);
$filterfolderid = 0;
if (($filters['job:folder_operator'] ?? select::ANY_VALUE) == select::EQUAL_TO) {
    $filterfolderid = (int) ($filters['job:folder_value'] ?? 0);
    if ($filterfolderid > 0 && !folder::record_exists($filterfolderid)) {
        $filters['job:folder_operator'] = select::ANY_VALUE;
        unset($filters['job:folder_value']);
        user_filter_manager::set($reportid, $filters);
        $filterfolderid = 0;
    }
}

$PAGE->requires->js_call_amd('tool_capscheduler/description_modal', 'init');
$PAGE->requires->js_call_amd('tool_capscheduler/activate_job', 'init');
$PAGE->requires->js_call_amd('tool_capscheduler/bulk_actions', 'init', ['tool-capscheduler-bulk']);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('jobs', 'tool_capscheduler'));

// Tabs "Jobs" and "Archive".
$tabs = [
    new tabobject(
        'jobs',
        new moodle_url('/admin/tool/capscheduler/index.php'),
        get_string('report_tab_jobs', 'tool_capscheduler')
    ),
    new tabobject(
        'archive',
        new moodle_url('/admin/tool/capscheduler/index.php', ['archived' => 1]),
        get_string('report_tab_archive', 'tool_capscheduler')
    ),
];
echo $OUTPUT->tabtree($tabs, $archived ? 'archive' : 'jobs');

// Buttons to add or import jobs, to manage the folders and to see the upcoming runs, only on the tab "Jobs".
// Users who can only view the jobs get a note instead, and only the button of the upcoming runs.
$upcomingbutton = $OUTPUT->single_button(
    new moodle_url('/admin/tool/capscheduler/upcoming.php'),
    get_string('upcoming', 'tool_capscheduler'),
    'get'
);
if (!access::can_manage()) {
    echo $OUTPUT->notification(get_string('job_viewonly', 'tool_capscheduler'), 'info', false);
    echo html_writer::div($upcomingbutton, 'd-flex gap-2 mb-3');
} else if (!$archived) {
    echo html_writer::div(
        $OUTPUT->single_button(
            new moodle_url('/admin/tool/capscheduler/edit.php', $filterfolderid > 0 ? ['folderid' => $filterfolderid] : []),
            get_string('job_add', 'tool_capscheduler'),
            'get',
            ['type' => \core\output\single_button::BUTTON_PRIMARY]
        ) .
        $OUTPUT->single_button(
            new moodle_url('/admin/tool/capscheduler/import.php'),
            get_string('job_import', 'tool_capscheduler'),
            'get'
        ) .
        $OUTPUT->single_button(
            new moodle_url('/admin/tool/capscheduler/folders.php'),
            get_string('folders_manage', 'tool_capscheduler'),
            'get'
        ) .
        $upcomingbutton,
        'd-flex gap-2 mb-3'
    );
}

echo $report->output();

// Actions on several jobs in the sticky footer, see bulk.php. The form is hidden until JavaScript adds the
// selected rows of the report to it (amd/src/bulk_actions.js); without JavaScript a hint is shown instead.
$options = html_writer::tag('option', get_string('bulk_choose', 'tool_capscheduler'), ['value' => '']);
foreach (bulk::get_actions($archived) as $value => $label) {
    $options .= html_writer::tag('option', $label, ['value' => $value]);
}
$content = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'archived', 'value' => (int) $archived]) .
    html_writer::span(get_string('bulk_count', 'tool_capscheduler', 0), 'me-3', ['data-region' => 'count']) .
    html_writer::label(
        get_string('bulk_withselected', 'tool_capscheduler'),
        'tool-capscheduler-bulk-action',
        false,
        ['class' => 'me-2']
    ) .
    html_writer::tag('select', $options, [
        'name' => 'bulkaction',
        'id' => 'tool-capscheduler-bulk-action',
        'class' => 'form-select w-auto me-2',
    ]) .
    html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('bulk_apply', 'tool_capscheduler'),
        'disabled' => 'disabled',
        'data-region' => 'apply',
    ]);
$form = html_writer::tag('form', $content, [
    'method' => 'post',
    'action' => (new moodle_url('/admin/tool/capscheduler/bulk.php'))->out(false),
    'id' => 'tool-capscheduler-bulk',
    'class' => 'd-none align-items-center',
]);
$nojs = html_writer::tag('noscript', html_writer::span(get_string('bulk_nojs', 'tool_capscheduler'), 'text-muted'));
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->render(new \core\output\sticky_footer($form . $nojs, 'justify-content-start'));

echo $OUTPUT->footer();
