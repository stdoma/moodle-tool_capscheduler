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
 * English language strings of the capability scheduler.
 *
 * @package    tool_capscheduler
 * @category   string
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['bulk_apply'] = 'Apply';
$string['bulk_choose'] = 'Choose action...';
$string['bulk_count'] = '{$a} selected';
$string['bulk_done'] = '{$a->action}: {$a->count} job(s) processed.';
$string['bulk_folder'] = 'Target folder';
$string['bulk_intro'] = 'The action is carried out for the following jobs. Skipped jobs stay unchanged.';
$string['bulk_noaction'] = 'None of the selected jobs can be processed.';
$string['bulk_nojs'] = 'Actions on several jobs need JavaScript. Please use the actions of the single jobs instead.';
$string['bulk_noselection'] = 'No jobs selected.';
$string['bulk_result'] = 'Result';
$string['bulk_skip_active'] = 'already active';
$string['bulk_skip_archived'] = 'archived';
$string['bulk_skip_inactive'] = 'already inactive';
$string['bulk_skip_notarchived'] = 'not archived';
$string['bulk_skip_precheck'] = 'errors in the precheck';
$string['bulk_skip_requirements'] = 'target, rule or upcoming run missing';
$string['bulk_skip_reverse'] = 'Reverse jobs are not exported.';
$string['bulk_skipped'] = '{$a} job(s) skipped:';
$string['bulk_title'] = '{$a->action}: {$a->count} job(s)';
$string['bulk_willprocess'] = 'Will be processed';
$string['bulk_willprocess_warnings'] = 'Will be processed (warnings in the precheck)';
$string['bulk_willskip'] = 'Skipped: {$a}';
$string['bulk_withselected'] = 'With selected jobs';

$string['capscheduler:view'] = 'View scheduled capability changes';

$string['cli_cancelled'] = 'Cancelled, the job was not run.';
$string['cli_confirm'] = 'Run the job "{$a}" now?';
$string['cli_help'] = 'Lists the jobs of the capability scheduler, shows the precheck of a job or runs a job.

Running a job here is the same as "Run now" on the job list: the job runs regardless of its schedule,
also when it is inactive, but not if the precheck finds errors. Archived jobs cannot run.

Options:
-l, --list             List the jobs that are not archived: ID, status, next run, name and folder
-i, --id=ID            The job for --precheck and --run
-p, --precheck         Show the precheck of the job: counts, errors and warnings
-a, --all              With --precheck or --run: show all entries of the precheck
-r, --run              Run the job; shows the precheck first and asks for confirmation
-n, --non-interactive  With --run: run without asking
-h, --help             Print this help

Exit codes: 0 = done, 1 = invalid options or job, 2 = precheck with errors or run not successful

Examples:
$ php public/admin/tool/capscheduler/cli/run_job.php --list
$ php public/admin/tool/capscheduler/cli/run_job.php --id=5 --precheck --all
$ sudo -u www-data php public/admin/tool/capscheduler/cli/run_job.php --id=5 --run --non-interactive';
$string['cli_idrequired'] = 'Choose the job with --id, see --help.';
$string['cli_nojobs'] = 'There are no jobs that are not archived.';

$string['description_show'] = 'Show details';

$string['error_cannotactivate'] = 'The job cannot be activated. It needs at least one target, one rule and a schedule with an upcoming run, and must not be archived.';
$string['error_capabilityinvalid'] = 'This capability does not exist.';
$string['error_capabilitynotincontext'] = 'This capability cannot be overridden at the target level of the job.';
$string['error_contextinvalid'] = 'The selected category or course does not exist.';
$string['error_contextlevel'] = 'The selected context does not match the target level of the job.';
$string['error_duplicatepattern'] = 'This job already contains this pattern.';
$string['error_duplicaterule'] = 'This job already contains a rule for this role and capability.';
$string['error_duplicatetarget'] = 'This job already contains this category or course.';
$string['error_enddate'] = 'The end date must be after the start date.';
$string['error_folderinvalid'] = 'The selected folder does not exist.';
$string['error_folderparent'] = 'Folders can only be created on one level.';
$string['error_holidayday'] = 'Please choose a valid day.';
$string['error_holidayexists'] = 'This day is already in the list of holidays.';
$string['error_holidayfile'] = 'The file is no iCalendar file (.ics) or contains no events.';
$string['error_holidaypast'] = 'Please choose today or a day in the future.';
$string['error_intervaldays'] = 'Please enter an interval of at least one day.';
$string['error_intervaltime'] = 'Please enter a valid time of day.';
$string['error_jobarchived'] = 'The job is archived and can only be viewed. Restore it first to change it.';
$string['error_jobinvalid'] = 'The job does not exist.';
$string['error_jobnotarchived'] = 'Only archived jobs can be deleted. Archive the job first.';
$string['error_maxdelaytask'] = 'The maximum delay must not be shorter than the interval of the scheduled task ({$a}), otherwise the job would never run. Enter a longer delay here or in the plugin settings, or let the scheduled task run more often.';
$string['error_nameempty'] = 'Please enter a name.';
$string['error_nomanage'] = 'Only site administrators can change jobs, folders and holidays, run jobs or undo runs.';
$string['error_patternempty'] = 'The pattern must contain at least one character other than * and ?.';
$string['error_patternfield'] = 'Course categories can only be compared by their ID number.';
$string['error_patternlength'] = 'The pattern must not be longer than 255 characters.';
$string['error_recipients'] = 'Please select at least one recipient, or choose the global recipients.';
$string['error_reverseduplicate'] = 'Reverse jobs cannot be duplicated: their entries belong to one run of their original job.';
$string['error_reverseexport'] = 'Reverse jobs are not exported: their entries belong to the course categories and courses of this site.';
$string['error_reversejobcontent'] = 'Reverse jobs have no targets or rules, but entries from a run of their original job.';
$string['error_roleinvalid'] = 'The selected role does not exist.';
$string['error_runlocked'] = 'The job is running already. Please try again later.';
$string['error_runtimes'] = 'Please enter at least one run time.';
$string['error_startdate'] = 'Please enter a start date for the interval.';

$string['event_folder_created'] = 'Folder created';
$string['event_folder_deleted'] = 'Folder deleted';
$string['event_folder_updated'] = 'Folder changed';
$string['event_job_activated'] = 'Job activated';
$string['event_job_archived'] = 'Job archived';
$string['event_job_created'] = 'Job created';
$string['event_job_deactivated'] = 'Job deactivated';
$string['event_job_deleted'] = 'Job deleted';
$string['event_job_duplicated'] = 'Job duplicated';
$string['event_job_exported'] = 'Job exported';
$string['event_job_imported'] = 'Job imported';
$string['event_job_restored'] = 'Job restored';
$string['event_job_updated'] = 'Job settings changed';
$string['event_reverse_updated'] = 'Entries of reverse job removed';
$string['event_rules_updated'] = 'Rules of a job changed';
$string['event_run_completed'] = 'Run of a job finished';
$string['event_schedule_updated'] = 'Schedule of a job changed';
$string['event_targets_updated'] = 'Targets of a job changed';

$string['folder_add'] = 'Add folder';
$string['folder_bulkdeleteconfirm'] = 'Do you really want to delete the selected folders ({$a->count})? Their jobs ({$a->jobs}) are kept and moved out of the folders.';
$string['folder_bulkdeleted'] = 'Folders deleted: {$a}';
$string['folder_deleteconfirm'] = 'Do you really want to delete the folder "{$a->name}"? Its jobs ({$a->jobs}) are kept and moved out of the folder.';
$string['folder_deleted'] = 'The folder has been deleted.';
$string['folder_description'] = 'Description';
$string['folder_edit'] = 'Edit folder';
$string['folder_jobs'] = 'Jobs';
$string['folder_name'] = 'Name';
$string['folder_none'] = 'There are no folders yet.';
$string['folder_saved'] = 'The folder has been saved.';
$string['folder_withselected'] = 'With selected folders';
$string['folders'] = 'Folders';
$string['folders_manage'] = 'Manage folders';

$string['history'] = 'History';
$string['history_back'] = 'Back to the history';
$string['history_col_capability'] = 'Capability';
$string['history_col_change'] = 'Change';
$string['history_col_duration'] = 'Duration';
$string['history_col_role'] = 'Role';
$string['history_col_started'] = 'Started';
$string['history_col_target'] = 'Target';
$string['history_col_trigger'] = 'Started by';
$string['history_details'] = 'Show changes';
$string['history_empty'] = 'The job has not run yet.';
$string['history_lastrun'] = 'Last run: {$a->time} – {$a->status}';
$string['history_nochanges'] = 'No changes were logged for this run.';
$string['history_purged'] = 'The single changes of this run were deleted at the end of the retention period.';
$string['history_run_title'] = 'Run of {$a}';
$string['history_showall'] = 'Show all {$a} changes';
$string['history_targetmissing'] = 'deleted (context {$a})';
$string['history_title'] = 'History: {$a}';
$string['history_toggle'] = 'Show or hide the changes';

$string['holiday_add'] = 'Add holiday';
$string['holiday_added'] = 'The holiday has been added.';
$string['holiday_allyears'] = 'All years';
$string['holiday_bulkdeleteconfirm'] = 'Do you really want to delete the selected holidays ({$a->count})?';
$string['holiday_bulkdeleted'] = 'Holidays deleted: {$a}';
$string['holiday_bulkupdated'] = 'Holidays changed: {$a}';
$string['holiday_day'] = 'Day';
$string['holiday_dayformat'] = '%a, %d %b %Y';
$string['holiday_deleteconfirm'] = 'Do you really want to delete the holiday on {$a}?';
$string['holiday_deleted'] = 'The holiday has been deleted.';
$string['holiday_disable'] = 'Ignore';
$string['holiday_enable'] = 'Consider';
$string['holiday_enabled'] = 'Considered';
$string['holiday_enabled_short'] = 'Cons.';
$string['holiday_file'] = 'Calendar file';
$string['holiday_file_help'] = 'An iCalendar file (.ics) with the holidays, e.g. downloaded from a public holiday calendar or exported from Outlook or Google Calendar. Every event is taken as a holiday; events over several days are taken day by day.';
$string['holiday_import'] = 'Import calendar file';
$string['holiday_import_apply'] = 'Import';
$string['holiday_import_done'] = 'Holidays imported: {$a}';
$string['holiday_import_intro'] = 'Upload an iCalendar file (.ics). Before the days are imported, you see a preview and choose which new days are considered. Days on a weekend are marked and not ticked: they do not count anyway and are only imported if you tick them. Days that are in the list already stay as they are.';
$string['holiday_import_isknown'] = 'Already in the list – stays as it is';
$string['holiday_import_isnew'] = 'New';
$string['holiday_import_nodate'] = '"{$a}" has no valid date and was skipped.';
$string['holiday_import_nonew'] = 'The file contains no new days.';
$string['holiday_import_preview'] = 'Preview of the import';
$string['holiday_import_repeating'] = '"{$a}" is a repeating event; only its first day was taken.';
$string['holiday_import_status'] = 'Status';
$string['holiday_import_toolong'] = '"{$a->name}" lasts longer than {$a->max} days; only the first {$a->max} days were taken.';
$string['holiday_name'] = 'Name';
$string['holiday_updated'] = 'The holiday has been changed.';
$string['holiday_weekend'] = 'Weekend – does not count anyway';
$string['holiday_withselected'] = 'With selected holidays';
$string['holiday_year'] = 'Year';
$string['holidays'] = 'Holidays';
$string['holidays_intro'] = 'No pre-warnings are sent on considered holidays and on weekends: the pre-warning is sent on the working day before. Days in the past are deleted automatically.';
$string['holidays_none'] = 'There are no holidays yet. Add a day or import a calendar file.';

$string['import_done'] = '{$a} job(s) imported. Imported jobs are inactive: please check and activate them.';
$string['import_error_empty'] = 'The file contains no jobs.';
$string['import_error_format'] = 'The file is not an export of the capability scheduler.';
$string['import_error_name'] = 'The job has no name.';
$string['import_error_reverse'] = 'Reverse jobs are not imported. They are created with the option "Create reverse job" of their job.';
$string['import_error_targetlevel'] = 'The target level of the job is unknown.';
$string['import_error_version'] = 'The file has the format version {$a}, which this version of the plugin cannot read.';
$string['import_file'] = 'Export file';
$string['import_file_help'] = 'A file exported with the capability scheduler (JSON), from this or another site. The next step shows a preview; nothing is saved before you confirm it.';
$string['import_folder_new'] = 'Create new folder "{$a}"';
$string['import_intro'] = 'Check what was found on this site for every job. Targets and rules that were not found are left out. Imported jobs are inactive, so nothing changes until you activate them.';
$string['import_job'] = 'Import';
$string['import_job_text'] = 'Import this job';
$string['import_nofile'] = 'The uploaded file was not found. Please upload it again.';
$string['import_noname'] = '(without name)';
$string['import_notfound'] = 'not found';
$string['import_pattern_unusable'] = 'pattern not usable';
$string['import_preview'] = 'Preview of the import';
$string['import_rule_unusable'] = 'role or capability not found';
$string['import_warn_exists'] = 'A job with this name already exists.';
$string['import_warn_notarget'] = 'None of the targets was found on this site.';
$string['import_warn_schedule'] = 'The schedule could not be read. The job is imported without schedule.';

$string['job_action_disabled'] = '{$a->action} ({$a->reason})';
$string['job_activate'] = 'Activate';
$string['job_activate_requirements'] = 'The job needs at least one target, one rule and a schedule with an upcoming run before it can be activated.';
$string['job_activateconfirm'] = 'Do you really want to activate the job "{$a}"? Its permission changes will then be carried out according to its schedule.';
$string['job_activated'] = 'The job "{$a}" has been activated.';
$string['job_add'] = 'Add job';
$string['job_archive'] = 'Archive';
$string['job_archiveconfirm'] = 'Do you really want to archive the job "{$a}"? The job is deactivated and moved to the archive.';
$string['job_archived'] = 'The job "{$a}" has been archived.';
$string['job_archivednotice'] = 'This job is archived. It can only be viewed; restore it to change it.';
$string['job_copyname'] = 'Copy of {$a}';
$string['job_createreverse'] = 'Create reverse job';
$string['job_createreverse_help'] = 'If enabled, an inactive reverse job is created after the next successful run of this job. The reverse job restores the permissions that were in place before this run, per course category or course; only the permissions the run changed are included. It is planned and activated like a normal job. After it was created, this option is switched off again; enable it again to get a reverse job of a later run. You are notified when a reverse job was created.';
$string['job_deactivate'] = 'Deactivate';
$string['job_deactivateconfirm'] = 'Do you really want to deactivate the job "{$a}"? No further changes are carried out until it is activated again. Changes already made are kept.';
$string['job_deactivated'] = 'The job "{$a}" was changed and has been deactivated. Please review it and activate it again.';
$string['job_deactivatedmanually'] = 'The job "{$a}" has been deactivated.';
$string['job_delete'] = 'Delete';
$string['job_deleteconfirm'] = 'Do you really want to delete the job "{$a}" permanently? Its targets, rules and history are deleted as well. What was changed stays traceable in the Moodle logs.';
$string['job_deleted'] = 'The job "{$a}" has been deleted.';
$string['job_description'] = 'Description';
$string['job_duplicate'] = 'Duplicate';
$string['job_duplicateconfirm'] = 'Do you really want to duplicate the job "{$a}"? The copy is created inactive and opens for editing.';
$string['job_duplicated'] = 'The job "{$a}" has been duplicated. Please check the copy and activate it.';
$string['job_edit'] = 'Edit job';
$string['job_enddate'] = 'End date';
$string['job_export'] = 'Export';
$string['job_folder'] = 'Folder';
$string['job_folder_filter'] = 'Show only the jobs of this folder';
$string['job_folder_help'] = 'Folder in which the job is shown in the job list. Folders only help to keep the list organised: moving a job to another folder does not change its targets, rules or schedule and does not deactivate it.';
$string['job_folder_none'] = 'No folder';
$string['job_import'] = 'Import jobs';
$string['job_intervaldays'] = 'Interval in days';
$string['job_intervaldays_help'] = 'The job runs on the start date and then again after this number of days, always at the same time. 1 means daily, 7 weekly.';
$string['job_intervaltime'] = 'Time of day';
$string['job_maxdelay'] = 'Maximum delay';
$string['job_maxdelay_global'] = 'If disabled, the global setting is used (currently {$a}).';
$string['job_maxdelay_help'] = 'If a scheduled run cannot start within this time, it is marked as missed and not executed. Leave disabled to use the global setting.';
$string['job_move'] = 'Move to folder';
$string['job_name'] = 'Name';
$string['job_navigation'] = 'Go to';
$string['job_nextrun'] = 'Next run';
$string['job_recipientmode'] = 'Notification recipients';
$string['job_recipientmode_add'] = 'Global recipients and the following persons';
$string['job_recipientmode_global'] = 'Global recipients only';
$string['job_recipientmode_help'] = 'Who is notified about this job. The global recipients are set in the settings of the plugin. The job can notify further persons in addition, or only its own persons instead of the global recipients. If none of the persons of the job can be notified anymore, the global recipients are notified instead, so no notification gets lost. Changing the recipients deactivates the job.';
$string['job_recipientmode_replace'] = 'Only the following persons, instead of the global recipients';
$string['job_recipients'] = 'Persons';
$string['job_recipients_global'] = 'Global recipients ({$a->setting}): {$a->names}';
$string['job_recipients_globalall'] = 'Global recipients ({$a->setting}): all site administrators – {$a->names}';
$string['job_recipients_help'] = 'Persons who can be selected: site administrators and users with the capability "View scheduled capability changes" (tool/capscheduler:view) in the system context. Grant the capability with a role assignment in the system context.

Persons who can no longer be notified, e.g. because they were deleted, suspended or lost the capability, are skipped and marked in the list. If none of the persons is left, the global recipients are notified instead, so no notification gets lost.';
$string['job_recipients_invalid'] = '(can no longer be notified)';
$string['job_recipients_invalidnote'] = 'Some of the selected persons can no longer be notified: they no longer exist or lost the capability. Please check the list.';
$string['job_recipients_none'] = 'No persons selected';
$string['job_recipients_setting'] = 'plugin setting';
$string['job_restore'] = 'Restore';
$string['job_restored'] = 'The job "{$a}" has been restored. It is inactive and has to be activated again.';
$string['job_run'] = 'Run now';
$string['job_run_missing'] = 'target or rule missing';
$string['job_runtime'] = 'Run time {no}';
$string['job_runtimes'] = 'Run times';
$string['job_runtimes_add'] = 'Add {no} more run times';
$string['job_runtimes_help'] = 'Tick "Enable" for every run time at which the job should run. Run times without tick are ignored when saving. Past run times stay in the list, but only future ones count for the next run.';
$string['job_saved'] = 'The job "{$a}" has been saved.';
$string['job_schedule'] = 'Schedule';
$string['job_schedule_daily'] = 'Daily at {$a}';
$string['job_schedule_ended'] = 'Interval ended';
$string['job_schedule_everyndays'] = 'Every {$a->days} days at {$a->time}';
$string['job_schedule_listopen'] = 'Fixed run times · {$a->open} of {$a->total} open';
$string['job_schedule_listpast'] = 'All run times have passed';
$string['job_schedule_noend'] = 'No end date';
$string['job_schedule_none'] = 'No schedule';
$string['job_schedule_until'] = 'until {$a}';
$string['job_scheduletype'] = 'Schedule type';
$string['job_scheduletype_help'] = 'When the job is carried out automatically. Without a schedule, the job only runs when started manually. With an interval, it runs every n days at the given time, starting on the start date; a run on the end date still takes place. With fixed run times, it runs at each of the given dates and times. All times refer to the timezone of the site. Changing the schedule deactivates the job.';
$string['job_scheduletype_interval'] = 'Interval';
$string['job_scheduletype_list'] = 'Fixed run times';
$string['job_scheduletype_none'] = 'No schedule (manual runs only)';
$string['job_select'] = 'Select job "{$a}"';
$string['job_startdate'] = 'Start date';
$string['job_status'] = 'Status';
$string['job_status_active'] = 'Active';
$string['job_status_active_short'] = 'a';
$string['job_status_inactive'] = 'Inactive';
$string['job_status_inactive_short'] = 'i';
$string['job_status_short'] = 'St.';
$string['job_targetlevel'] = 'Target level';
$string['job_targetlevel_course'] = 'Courses';
$string['job_targetlevel_course_short'] = 'C';
$string['job_targetlevel_coursecat'] = 'Course categories';
$string['job_targetlevel_coursecat_short'] = 'CC';
$string['job_targetlevel_help'] = 'Defines whether the targets of this job are course categories or single courses. Permissions set in a course category are inherited by all subcategories and courses in it.';
$string['job_targetlevel_locked'] = 'The target level cannot be changed because the job already has targets or rules.';
$string['job_targetlevel_short'] = 'TL';
$string['job_view'] = 'View job';
$string['job_viewonly'] = 'You can view the jobs and export them. Only site administrators can change, activate or run them.';
$string['job_warnmode'] = 'Pre-warning';
$string['job_warnmode_global'] = 'Use global setting (currently: {$a})';
$string['job_warnmode_help'] = 'Whether a notification with the precheck result is sent before a scheduled run. Pre-warnings are never sent on weekends and holidays; if the warning time falls on such a day, it is sent on the working day before.';
$string['job_warnmode_off'] = 'Never';
$string['job_warnmode_on'] = 'Always';
$string['jobs'] = 'Jobs';

$string['list_more'] = '… and {$a} more';

$string['message_invalidrecipients'] = 'Note: some of the persons who should be notified about the job {$a} can no longer be notified. Please check the notification recipients of the job.';
$string['message_prewarning'] = 'The job {$a->link} runs on {$a->time}. Result of the precheck at this moment:';
$string['message_prewarning_changed'] = 'The run time has changed: the pre-warning sent before was for {$a}.';
$string['message_prewarning_error'] = 'The run would be aborted, nothing would be changed. Please check the job before the run.';
$string['message_prewarning_joberrors'] = 'In addition, the job as a whole has {$a} error(s), e.g. no targets or no rules.';
$string['message_prewarning_precheck'] = 'Show the precheck';
$string['message_prewarning_subject'] = 'Capability scheduler: "{$a->name}" runs on {$a->time}';
$string['message_prewarning_subject_changed'] = '(run time changed)';
$string['message_prewarning_subject_error'] = 'ATTENTION – Capability scheduler: "{$a->name}" would be aborted on {$a->time}';
$string['message_prewarning_subject_warning'] = 'Please check – Capability scheduler: "{$a->name}" runs on {$a->time} with warnings';
$string['message_prewarning_warning'] = 'The run is carried out, but some changes may not have the intended effect. Please check the warnings before the run.';
$string['message_reversecreated'] = 'The job {$a->original} has run and changed {$a->count} permission(s). The inactive reverse job {$a->reverse} has been created, which can restore the permissions from before this run. It only runs after you set its schedule and activate it.';
$string['message_reversecreated_subject'] = 'Capability scheduler: reverse job of "{$a}" created – please plan it';
$string['message_runproblem_aborted'] = 'The run of the job {$a} was aborted, because the precheck found errors. Nothing was changed.';
$string['message_runproblem_deactivated'] = 'The job was deactivated automatically after {$a} failed or aborted runs in a row. It only runs again when it is activated.';
$string['message_runproblem_failed'] = 'The run of the job {$a} failed.';
$string['message_runproblem_history'] = 'Show the history';
$string['message_runproblem_missed'] = 'The job {$a->link} could not start within the maximum delay of {$a->maxdelay} at the following run times. Nothing was changed:';
$string['message_runproblem_missed_cron'] = 'Please check whether cron runs regularly and the scheduled task is enabled.';
$string['message_runproblem_origin'] = 'Started by: {$a}';
$string['message_runproblem_scheduled'] = 'Planned time: {$a}';
$string['message_runproblem_started'] = 'Started: {$a}';
$string['message_runproblem_subject_aborted'] = 'ABORTED – Capability scheduler: "{$a}" was aborted';
$string['message_runproblem_subject_deactivated'] = '(job deactivated)';
$string['message_runproblem_subject_failed'] = 'ERROR – Capability scheduler: "{$a}" failed';
$string['message_runproblem_subject_missed'] = 'Missed – Capability scheduler: "{$a}" did not run';
$string['message_targetdeleted_cleaned'] = 'The course category or course "{$a}" was deleted in Moodle. It was removed automatically from the following jobs, so there is nothing more to do.';
$string['message_targetdeleted_deactivated'] = '– deactivated, as no target is left';
$string['message_targetdeleted_kept'] = 'The course category or course "{$a}" was deleted in Moodle. It is a target of the following jobs. It stays in the jobs and is skipped with a warning when they run. Please check the jobs and remove the target.';
$string['message_targetdeleted_subject'] = 'Capability scheduler: "{$a}" was deleted';
$string['messageprovider:prewarning'] = 'Pre-warning before a scheduled run';
$string['messageprovider:reversecreated'] = 'Reverse job created';
$string['messageprovider:runproblem'] = 'Failed, aborted or missed run';
$string['messageprovider:targetdeleted'] = 'A target of a job was deleted in Moodle';

$string['pattern_add'] = 'Add pattern';
$string['pattern_added'] = 'The pattern has been added.';
$string['pattern_deleteconfirm'] = 'Do you really want to remove the pattern "{$a}" from this job? The job will be deactivated.';
$string['pattern_deleted'] = 'The pattern has been removed.';
$string['pattern_field'] = 'Compare with';
$string['pattern_field_help'] = 'Whether the pattern is compared with the ID number or the short name of the courses.

**Important:** By default, teachers can also change the short name and the ID number of their courses (capabilities moodle/course:changeshortname and moodle/course:changeidnumber). Whoever may do this can rename a course so that a pattern finds it, or no longer finds it. For jobs where this must not happen, select the courses directly, use a job for course categories (only managers can change their ID numbers), or remove these capabilities from teachers. The precheck and the pre-warning show which courses a pattern finds at that moment.';
$string['pattern_field_idnumber'] = 'ID number';
$string['pattern_field_shortname'] = 'Short name';
$string['pattern_intro'] = 'A pattern adds all course categories or courses whose ID number (for courses also: short name) matches it, from the whole site. It is resolved whenever the job is checked or runs, so categories or courses created later are included as well. Names are never compared.';
$string['pattern_label'] = '{$a->pattern} ({$a->field})';
$string['pattern_matches'] = 'Found now';
$string['pattern_nomatch'] = 'Nothing found at the moment';
$string['pattern_pattern'] = 'Pattern';
$string['pattern_pattern_help'] = '<code>&#42;</code> stands for any number of characters, also none, <code>?</code> for exactly one character. Both can be used anywhere. Upper and lower case does not matter.

Examples for the ID numbers SMSB-WiSe26 and SMSB-WiSe26-WPM:

* <code>SMSB-WiSe26&#42;</code> finds both
* <code>&#42;-WiSe26-&#42;</code> finds only SMSB-WiSe26-WPM
* <code>&#42;WiSe26</code> finds only SMSB-WiSe26

For the next semester, change the pattern once, e.g. to <code>SMSB-SoSe27&#42;</code>.';
$string['pattern_short'] = 'Pattern: {$a}';
$string['patterns'] = 'Targets by pattern';

$string['pluginname'] = 'Capability scheduler';

$string['precheck'] = 'Precheck';
$string['precheck_activate_anyway'] = 'Activate anyway';
$string['precheck_activate_blocked'] = 'Fix the errors to activate the job.';
$string['precheck_activate_errors'] = 'The precheck found errors. The job cannot be activated until they are fixed.';
$string['precheck_activate_ok'] = 'The precheck found no problems. Do you want to activate the job now?';
$string['precheck_activate_title'] = 'Activate job "{$a}"';
$string['precheck_activate_warnings'] = 'The precheck found warnings. Some changes may not have the intended effect. Do you want to activate the job anyway?';
$string['precheck_affected'] = '{$a->categories} course categories, {$a->courses} courses';
$string['precheck_affected_course'] = 'This course';
$string['precheck_alltargetsmissing'] = 'None of the targets exists anymore. The job has nothing left to change.';
$string['precheck_capabilitylevel'] = 'The capability cannot be set at the target level of the job.';
$string['precheck_capabilitylevel_short'] = 'Not at the target level';
$string['precheck_capabilitymissing'] = 'The capability no longer exists, e.g. because its plugin was uninstalled.';
$string['precheck_capabilitymissing_short'] = 'Capability missing';
$string['precheck_col_affected'] = 'Affected';
$string['precheck_col_current'] = 'Current value';
$string['precheck_col_new'] = 'New value';
$string['precheck_col_result'] = 'Result';
$string['precheck_col_target'] = 'Target';
$string['precheck_contextlevel'] = 'The target does not match the target level of the job.';
$string['precheck_contextlevel_short'] = 'Wrong target level';
$string['precheck_contextmissing'] = 'The course category or course no longer exists. It is skipped when the job runs.';
$string['precheck_contextmissing_short'] = 'Category or course missing';
$string['precheck_filter'] = 'Show';
$string['precheck_filter_all'] = 'All';
$string['precheck_filter_error'] = 'Errors';
$string['precheck_filter_none'] = 'No entries match the selected filter.';
$string['precheck_filter_ok'] = 'OK';
$string['precheck_filter_problems'] = 'Errors and warnings';
$string['precheck_filter_unchanged'] = 'Unchanged';
$string['precheck_filter_warning'] = 'Warnings';
$string['precheck_inherited'] = 'Lies in "{$a}", which is a target of the job as well: the permission is set there and inherited anyway.';
$string['precheck_inherited_short'] = 'Inherited from "{$a}"';
$string['precheck_intro'] = 'The precheck shows, for every target, role and capability, what the job would change now: the current and the new value. It also runs automatically with the pre-warning and right before every run. Errors stop the run, warnings do not. "Unchanged" means that the value is already right.';
$string['precheck_noentries'] = 'The reverse job has no entries.';
$string['precheck_noproblems'] = 'No errors or warnings.';
$string['precheck_norules'] = 'The job has no rules.';
$string['precheck_notargets'] = 'The job has no targets.';
$string['precheck_overridesbelow'] = 'Further down, {$a} override(s) set a different value and keep it there.';
$string['precheck_overridesbelow_short'] = '{$a} override(s) below';
$string['precheck_patternsnomatch'] = 'The patterns of the job find no course categories or courses at the moment.';
$string['precheck_prohibitabove'] = 'The capability is prohibited further up. Prohibit cannot be overridden, so this change has no effect.';
$string['precheck_prohibitabove_short'] = 'Prohibited above';
$string['precheck_reload'] = 'Check again';
$string['precheck_reverseconflict'] = 'The permission was changed since the original job ran (now: {$a->current}, set by the original: {$a->expected}). This entry is skipped, so the change is kept.';
$string['precheck_reverseconflict_short'] = 'Changed: {$a->current} instead of {$a->expected}';
$string['precheck_risks'] = 'The capability has risks: {$a}.';
$string['precheck_rolemissing'] = 'The role no longer exists.';
$string['precheck_rolemissing_short'] = 'Role missing';
$string['precheck_rolename_missing'] = 'Deleted role (ID {$a})';
$string['precheck_show'] = 'Show precheck';
$string['precheck_showall'] = 'Show all {$a} errors and warnings';
$string['precheck_status_error'] = 'Error';
$string['precheck_status_ok'] = 'OK';
$string['precheck_status_unchanged'] = 'Unchanged';
$string['precheck_status_warning'] = 'Warning';
$string['precheck_summary_error'] = 'The precheck found errors. The job cannot run until they are fixed.';
$string['precheck_summary_ok'] = 'The precheck found no problems.';
$string['precheck_summary_warning'] = 'The precheck found warnings. The job can run, but some changes may not have the intended effect.';
$string['precheck_title'] = 'Precheck: {$a}';
$string['precheck_toggle'] = 'Show or hide the errors and warnings';
$string['precheck_unchanged'] = 'The current value already matches the target value, nothing changes.';
$string['precheck_unchanged_short'] = 'Current value = target value';

$string['privacy:metadata:core_message'] = 'The plugin sends notifications to the recipients of the jobs: about pre-warnings, problems with runs, deleted targets and new reverse jobs.';
$string['privacy:metadata:field_capability'] = 'The capability.';
$string['privacy:metadata:field_contextid'] = 'The course category or course.';
$string['privacy:metadata:field_day'] = 'The day.';
$string['privacy:metadata:field_field'] = 'Whether the pattern is compared with the ID number or the short name.';
$string['privacy:metadata:field_jobid'] = 'The job.';
$string['privacy:metadata:field_jobname'] = 'The name of the job at the time of the run.';
$string['privacy:metadata:field_name'] = 'The name.';
$string['privacy:metadata:field_pattern'] = 'The pattern.';
$string['privacy:metadata:field_permission'] = 'The permission.';
$string['privacy:metadata:field_recipient'] = 'The user who receives the notifications of the job.';
$string['privacy:metadata:field_roleid'] = 'The role.';
$string['privacy:metadata:field_runuserid'] = 'The user who started the run by hand or undid a run.';
$string['privacy:metadata:field_timemodified'] = 'The time of the last change.';
$string['privacy:metadata:field_timestarted'] = 'The time the run started.';
$string['privacy:metadata:field_usermodified'] = 'The user who changed the record last.';
$string['privacy:metadata:tool_capscheduler_folder'] = 'Folders to group the jobs.';
$string['privacy:metadata:tool_capscheduler_holiday'] = 'Holidays on which no pre-warnings are sent.';
$string['privacy:metadata:tool_capscheduler_job'] = 'Jobs that change permissions at set times.';
$string['privacy:metadata:tool_capscheduler_pattern'] = 'Patterns of the jobs for course categories and courses.';
$string['privacy:metadata:tool_capscheduler_recipient'] = 'Users who receive the notifications of a job in addition to or instead of the global recipients.';
$string['privacy:metadata:tool_capscheduler_reverse'] = 'Entries of the reverse jobs: the permissions to restore.';
$string['privacy:metadata:tool_capscheduler_rule'] = 'Rules of the jobs: which permission is set for a role.';
$string['privacy:metadata:tool_capscheduler_run'] = 'Runs of the jobs.';
$string['privacy:metadata:tool_capscheduler_target'] = 'Course categories and courses the jobs change.';
$string['privacy:path:modified'] = 'Last changes';
$string['privacy:path:recipients'] = 'Notifications';
$string['privacy:path:runs'] = 'Runs';

$string['report_entity_job'] = 'Job';
$string['report_jobs'] = 'Jobs';
$string['report_tab_archive'] = 'Archive';
$string['report_tab_jobs'] = 'Jobs';

$string['reverse'] = 'Reverse job';
$string['reverse_bulkdeleteconfirm'] = 'Do you really want to remove the selected entries ({$a->count})? The reverse job will be deactivated.';
$string['reverse_bulkdeleted'] = 'Entries removed: {$a}';
$string['reverse_deleteconfirm'] = 'Do you really want to remove the entry "{$a}"? The reverse job will be deactivated.';
$string['reverse_deleted'] = 'The entry has been removed.';
$string['reverse_entries'] = 'Entries';
$string['reverse_expected'] = 'Set by the original';
$string['reverse_intro'] = 'When this reverse job runs, every entry is restored to the permission from before the run of the original job. An entry is only restored if it still has the permission the original set; otherwise it is skipped, so changes made in the meantime are kept. Entries can be removed, but not added.';
$string['reverse_jobdescription'] = '<p>Created automatically from the run of the job "{$a->name}" on {$a->date}. It restores the permissions from before this run.</p>';
$string['reverse_jobname'] = 'Reverse: {$a->name} ({$a->date})';
$string['reverse_jobs'] = 'Reverse jobs: {$a}';
$string['reverse_none'] = 'The reverse job has no entries.';
$string['reverse_of'] = 'Reverse job of: {$a}';
$string['reverse_ofdeleted'] = 'Reverse job of a deleted job';
$string['reverse_permission'] = 'Restored to';
$string['reverse_run_missing'] = 'Running needs at least one entry.';
$string['reverse_title'] = 'Entries: {$a}';
$string['reverse_withselected'] = 'With selected entries';

$string['rule_capability'] = 'Capability';
$string['rule_filter'] = 'Filter';
$string['rule_filter_placeholder'] = 'Capability or component';
$string['rule_filter_rulesonly'] = 'Show only capabilities with a rule';
$string['rule_intro'] = 'Choose a role and set the permissions this job should set for it. The rules apply to all targets of the job. "No change" means that the job does not touch this capability. "{$a->inherit}" removes an override in the target, so the value from further up applies again. "{$a->prohibit}" also applies in all subcategories and courses and cannot be allowed there again.';
$string['rule_nochange'] = 'No change';
$string['rule_role'] = 'Role';
$string['rule_saved'] = 'The rules have been saved.';
$string['rule_summary'] = '{$a->role}: {$a->capability} ({$a->permission})';
$string['rule_systemvalue'] = 'Default';
$string['rule_systemvalue_legend'] = '"Default" marks the value from the definition of the selected role (system level). Rows with a rule are highlighted in yellow.';
$string['rules'] = 'Rules';
$string['rules_title'] = 'Rules: {$a}';

$string['run_aborted'] = 'The job "{$a->name}" was not run: {$a->message}';
$string['run_change_changed'] = 'changed';
$string['run_change_error'] = 'failed';
$string['run_change_skipped'] = 'skipped';
$string['run_change_unchanged'] = 'unchanged';
$string['run_done'] = 'The job "{$a->name}" has been run: {$a->changed} permission(s) changed, {$a->unchanged} unchanged.';
$string['run_errors'] = 'The precheck found errors. The job can only run when they are fixed.';
$string['run_failed'] = 'The run of the job "{$a->name}" failed. All changes of the run were rolled back. Error: {$a->message}';
$string['run_intro'] = 'The rules of the job are set on its targets now, independent of the schedule and also if the job is inactive. The run is logged.';
$string['run_message_aborted'] = 'The precheck found {$a} error(s). Nothing was changed.';
$string['run_message_deactivated'] = 'The job was deactivated automatically after {$a} failed or aborted runs in a row.';
$string['run_message_interrupted'] = 'The run was interrupted, e.g. by a restart of the server. Only the changes listed in its details were made.';
$string['run_message_missed'] = 'The run could not start within the maximum delay of {$a}. Nothing was changed.';
$string['run_origin_cli'] = 'Command line';
$string['run_origin_manual'] = 'Manual';
$string['run_origin_schedule'] = 'Schedule';
$string['run_origin_undo'] = 'Undo';
$string['run_reverseconflict'] = 'Skipped: the permission was changed since the original job ran (now: {$a->current}, set by the original: {$a->expected}).';
$string['run_status_aborted'] = 'Aborted by precheck';
$string['run_status_failed'] = 'Failed';
$string['run_status_missed'] = 'Missed';
$string['run_status_running'] = 'Running';
$string['run_status_success'] = 'Successful';
$string['run_summary_none'] = 'no changes';
$string['run_title'] = 'Run job "{$a}" now';
$string['run_warnings'] = 'The precheck found warnings. Please check them before you run the job.';

$string['setting_autocleanup'] = 'Clean up deleted targets automatically';
$string['setting_autocleanup_desc'] = 'If a course category or course is deleted in Moodle, remove it from all jobs right away. The recipients are informed about it and have nothing more to do. A job without any target left is deactivated. If disabled, the target stays in the job and is skipped with a warning when the job runs; the recipients are informed so they can check the job.';
$string['setting_detailrows'] = 'Rows in expanded details';
$string['setting_detailrows_desc'] = 'How many rows are shown when details are expanded, e.g. the changes of a run in the history. If there are more, a link leads to the page with all rows.';
$string['setting_failurelimit'] = 'Deactivate after failures';
$string['setting_failurelimit_desc'] = 'A job is deactivated automatically after this number of failed or aborted runs by its schedule in a row, so it does not keep failing. Missed runs and runs started by hand do not count. 0 = never deactivate.';
$string['setting_heading_cleanup'] = 'Clean-up';
$string['setting_heading_cleanup_desc'] = 'What happens when a target of a job is deleted in Moodle.';
$string['setting_heading_display'] = 'Display';
$string['setting_heading_display_desc'] = 'Settings for the pages of the plugin.';
$string['setting_heading_execution'] = 'Execution';
$string['setting_heading_execution_desc'] = 'Settings for running the jobs by the scheduled task.';
$string['setting_heading_log'] = 'Log';
$string['setting_heading_log_desc'] = 'How long the details of the runs are kept.';
$string['setting_heading_notifications'] = 'Notifications';
$string['setting_heading_notifications_desc'] = 'Who is notified and whether a pre-warning is sent before a run. Jobs can override these defaults.';
$string['setting_heading_uninstall'] = 'Uninstall';
$string['setting_heading_uninstall_desc'] = 'When the plugin is uninstalled, its jobs, history and settings are deleted. The permissions the jobs have set (role overrides in course categories and courses) stay as they are. To take them back, undo the runs or run the reverse jobs before uninstalling, or change the permissions by hand on the permission pages of the course categories and courses.';
$string['setting_maxdelay'] = 'Maximum delay';
$string['setting_maxdelay_desc'] = 'If a scheduled run cannot start within this time (e.g. because cron was not running), it is marked as missed and not executed. Can be overridden per job.';
$string['setting_maxdelay_jobs'] = 'The following jobs cannot run, because their maximum delay is shorter than the interval of the scheduled task ({$a}). Please check their maximum delay or the setting above:';
$string['setting_prewarning'] = 'Send pre-warnings';
$string['setting_prewarning_desc'] = 'Send a notification with the precheck result before a job runs. Can be overridden per job.';
$string['setting_prewarninglead'] = 'Pre-warning lead time';
$string['setting_prewarninglead_desc'] = 'How long before a run the pre-warning is sent. If this falls on a weekend or a holiday, it is sent on the working day before.';
$string['setting_recipients'] = 'Notification recipients';
$string['setting_recipients_desc'] = 'Site administrators who receive notifications for all jobs. If none are selected, all site administrators are notified.';
$string['setting_retention'] = 'Keep change details for';
$string['setting_retention_desc'] = 'How long the single changes of a run are kept, counted from the end of the run. They are shown in the history and are needed to undo the run. Older changes are deleted every night; the runs stay in the history with the number of their changes, but can no longer be undone. If you shorten the period, the older changes are deleted the next night.';
$string['setting_retention_unlimited'] = 'Unlimited';
$string['setting_task'] = 'The jobs are run by the scheduled task "{$a->name}", at the latest every {$a->interval}.';
$string['setting_task_disabled'] = 'The scheduled task "{$a}" is disabled: no job runs according to its schedule.';
$string['setting_task_edit'] = 'Change the schedule of the task';
$string['settings'] = 'Settings';

$string['target_add'] = 'Add targets';
$string['target_added'] = '{$a} target(s) added.';
$string['target_bulkdeleteconfirm'] = 'Do you really want to remove the selected targets and patterns ({$a->count}) from this job? The job will be deactivated.';
$string['target_bulkdeleted'] = 'Removed from the job: {$a}';
$string['target_categories'] = 'Course categories';
$string['target_courses'] = 'Courses';
$string['target_deleteconfirm'] = 'Do you really want to remove "{$a}" from this job? The job will be deactivated.';
$string['target_deleted'] = 'The target has been removed.';
$string['target_inheritance'] = 'Permissions set in a course category are inherited by all its subcategories and courses. Subcategories therefore do not need to be selected separately.';
$string['target_missing'] = 'Deleted category or course (context {$a})';
$string['target_none'] = 'This job has no targets or patterns yet.';
$string['target_search'] = 'Search';
$string['target_search_help'] = 'Search by name, ID number or ID. Course categories are found by their name, their ID number or their ID; courses by their full name, short name, ID number or ID. Parts of words are found, upper and lower case does not matter. Categories or courses that are already targets of this job are not offered.';
$string['target_search_overflow'] = 'More than {$a} results. Please refine your search.';
$string['target_withselected'] = 'With selected targets and patterns';
$string['targets'] = 'Targets';
$string['targets_list'] = 'Targets and patterns of the job';
$string['targets_title'] = 'Targets: {$a}';

$string['task_dailycleanup'] = 'Clean up the capability scheduler';
$string['task_runjobs'] = 'Run scheduled capability changes';

$string['undo_action'] = 'Undo';
$string['undo_blocked'] = 'The run cannot be undone: {$a}';
$string['undo_blocked_archived'] = 'the job is archived or no longer exists.';
$string['undo_blocked_done'] = 'it was undone already.';
$string['undo_blocked_nochanges'] = 'it changed no permissions.';
$string['undo_blocked_purged'] = 'its single changes were deleted at the end of the retention period.';
$string['undo_blocked_status'] = 'only successful runs can be undone.';
$string['undo_blocked_undo'] = 'an undo cannot be undone. Run the job again instead.';
$string['undo_conflict'] = 'The permission was changed after the run, so the later change stays.';
$string['undo_done'] = 'The run of the job "{$a->name}" has been undone: {$a->changed} permission(s) reset, {$a->skipped} skipped.';
$string['undo_intro'] = 'The permissions changed by the run are set back to the values they had before. Permissions that were changed after the run, and course categories, courses or roles that no longer exist, are skipped. Undoing is logged as a run of its own.';
$string['undo_nothing'] = 'Nothing can be set back: all permissions of the run were changed since or no longer exist.';
$string['undo_of'] = 'Undo of the run of {$a}';
$string['undo_skipped'] = '{$a} permission(s) are skipped, see the list below.';
$string['undo_this'] = 'Undo this run';
$string['undo_title'] = 'Undo the run of {$a->time}: {$a->name}';
$string['undo_undone'] = 'Undone on {$a}';
$string['undo_willreset'] = 'Will be reset';
$string['undo_willskip'] = 'Will be skipped';

$string['upcoming'] = 'Upcoming runs';
$string['upcoming_days'] = '{$a} days';
$string['upcoming_filter_active'] = 'Active';
$string['upcoming_filter_all'] = 'All';
$string['upcoming_filter_inactive'] = 'Inactive';
$string['upcoming_holiday'] = 'Holiday';
$string['upcoming_intro'] = 'All run times of the jobs in the chosen period, according to their schedules. Archived jobs and jobs without schedule are not listed. The precheck shows the result at this moment; it is checked again with the pre-warning and before every run. No pre-warnings are sent on weekends and considered holidays.';
$string['upcoming_job'] = 'Job';
$string['upcoming_none'] = 'No runs in the chosen period.';
$string['upcoming_nowarning'] = 'none';
$string['upcoming_period'] = 'Period';
$string['upcoming_precheck'] = 'Precheck (now)';
$string['upcoming_precheck_errors'] = 'Errors: {$a}';
$string['upcoming_precheck_warnings'] = 'Warnings: {$a}';
$string['upcoming_show'] = 'Jobs';
$string['upcoming_time'] = 'Time';
$string['upcoming_warnpast'] = 'passed';
$string['upcoming_weekend'] = 'Weekend';
