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

namespace tool_capscheduler\form;

use html_writer;
use tool_capscheduler\local\access;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job;
use tool_capscheduler\local\notifier;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\scheduler;

/**
 * Form to create or edit the basic settings of a job.
 *
 * Based on {@see \core\form\persistent}: the form knows the job persistent,
 * fills itself from an existing job, maps the editor field for the
 * description to description/descriptionformat and runs the validation of the
 * persistent, so the error messages of {@see job} appear next to the fields.
 *
 * The schedule is part of this form as well. The fixed run times are not a
 * property of the job: they are returned as 'runtimes' and saved with
 * {@see job::set_runtimes()}. The same applies to the recipients of the job:
 * they are returned as 'recipients' and saved with {@see job::set_recipients()}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job_form extends \core\form\persistent {
    /** @var string Persistent class this form is based on. */
    protected static $persistentclass = job::class;

    /** @var string[] Buttons of the form, which are not part of the persistent. */
    protected static $fieldstoremove = ['submitbutton', 'saveandreturn'];

    /** @var string[] Fields of the form that are not properties of the job. */
    protected static $foreignfields = ['runtimes', 'runtimes_repeats', 'intervalhour', 'intervalminute', 'recipients'];

    /**
     * Define the form elements.
     *
     * The target level can only be chosen as long as the job has no targets or
     * rules, because they are bound to the chosen level.
     */
    public function definition() {
        $mform = $this->_form;
        $job = $this->get_job();

        $mform->addElement('header', 'general', get_string('general'));

        // Link to the original of a reverse job, or to the reverse jobs of this job.
        $reversenote = page_helper::reverse_note($job);
        if ($reversenote !== '') {
            $mform->addElement('static', 'reverseinfo', get_string('reverse', 'tool_capscheduler'), $reversenote);
        }

        // Name and description.
        $mform->addElement('text', 'name', get_string('job_name', 'tool_capscheduler'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('editor', 'description', get_string('job_description', 'tool_capscheduler'));
        $mform->setType('description', PARAM_RAW);

        // Folder of the job in the job list. Moving a job to another folder does not deactivate it.
        $folders = [0 => get_string('job_folder_none', 'tool_capscheduler')] + folder::get_options();
        $mform->addElement('select', 'folderid', get_string('job_folder', 'tool_capscheduler'), $folders);
        $mform->addHelpButton('folderid', 'job_folder', 'tool_capscheduler');

        // Target level: course categories or courses.
        $levels = [
            CONTEXT_COURSECAT => get_string('job_targetlevel_coursecat', 'tool_capscheduler'),
            CONTEXT_COURSE => get_string('job_targetlevel_course', 'tool_capscheduler'),
        ];
        $mform->addElement('select', 'targetlevel', get_string('job_targetlevel', 'tool_capscheduler'), $levels);
        $mform->addHelpButton('targetlevel', 'job_targetlevel', 'tool_capscheduler');

        // Lock the target level once the job has targets or rules.
        if ($job->get('id') && $job->has_targets_or_rules()) {
            $mform->hardFreeze('targetlevel');
            $mform->addElement(
                'static',
                'targetlevellocked',
                '',
                html_writer::span(get_string('job_targetlevel_locked', 'tool_capscheduler'), 'tool-capscheduler-formhint')
            );
        }

        // Maximum delay: disabled means "use the global setting", which is shown below the field.
        $mform->addElement(
            'duration',
            'maxdelay',
            get_string('job_maxdelay', 'tool_capscheduler'),
            ['optional' => true, 'defaultunit' => HOURSECS]
        );
        $mform->addHelpButton('maxdelay', 'job_maxdelay', 'tool_capscheduler');
        $mform->addElement(
            'static',
            'maxdelayglobal',
            '',
            html_writer::span(
                get_string('job_maxdelay_global', 'tool_capscheduler', format_time(get_config('tool_capscheduler', 'maxdelay'))),
                'tool-capscheduler-formhint'
            )
        );

        // Pre-warning mode. The global option shows the current global setting.
        $globalwarning = get_config('tool_capscheduler', 'prewarning')
            ? format_time(get_config('tool_capscheduler', 'prewarninglead'))
            : get_string('job_warnmode_off', 'tool_capscheduler');
        $warnmodes = [
            job::WARN_GLOBAL => get_string('job_warnmode_global', 'tool_capscheduler', $globalwarning),
            job::WARN_ON => get_string('job_warnmode_on', 'tool_capscheduler'),
            job::WARN_OFF => get_string('job_warnmode_off', 'tool_capscheduler'),
        ];
        $mform->addElement('select', 'warnmode', get_string('job_warnmode', 'tool_capscheduler'), $warnmodes);
        $mform->addHelpButton('warnmode', 'job_warnmode', 'tool_capscheduler');

        // Notification recipients: the global ones, or the recipients of the job in addition or instead.
        // The global recipients are shown below the selection, as they are used as fallback in every mode.
        // The list of recipients is only shown if the job has its own recipients.
        $modes = [
            job::RECIPIENTS_GLOBAL => get_string('job_recipientmode_global', 'tool_capscheduler'),
            job::RECIPIENTS_ADD => get_string('job_recipientmode_add', 'tool_capscheduler'),
            job::RECIPIENTS_REPLACE => get_string('job_recipientmode_replace', 'tool_capscheduler'),
        ];
        $mform->addElement('select', 'recipientmode', get_string('job_recipientmode', 'tool_capscheduler'), $modes);
        $mform->addHelpButton('recipientmode', 'job_recipientmode', 'tool_capscheduler');
        $mform->addElement('static', 'recipientsglobal', '', $this->get_global_recipients_note());
        $mform->addElement(
            'autocomplete',
            'recipients',
            get_string('job_recipients', 'tool_capscheduler'),
            $this->get_recipient_options(),
            ['multiple' => true, 'noselectionstring' => get_string('job_recipients_none', 'tool_capscheduler')]
        );
        $mform->setType('recipients', PARAM_INT);
        $mform->addHelpButton('recipients', 'job_recipients', 'tool_capscheduler');
        $mform->hideIf('recipients', 'recipientmode', 'eq', job::RECIPIENTS_GLOBAL);
        if ($job->get('id') && notifier::get_invalid_recipients($job->get('id'))) {
            $mform->addElement(
                'static',
                'recipientsinvalid',
                '',
                html_writer::span(get_string('job_recipients_invalidnote', 'tool_capscheduler'), 'text-danger')
            );
            $mform->hideIf('recipientsinvalid', 'recipientmode', 'eq', job::RECIPIENTS_GLOBAL);
        }

        // Reverse job, not for reverse jobs themselves. Wrapped in a group, so the label is shown on the left
        // like for all other fields and the checkbox itself only says "Enable".
        if (!$job->is_reverse()) {
            $mform->addGroup(
                [
                    $mform->createElement('advcheckbox', 'createreverse', '', get_string('enable')),
                ],
                'createreversegroup',
                get_string('job_createreverse', 'tool_capscheduler'),
                ' ',
                false
            );
            $mform->addHelpButton('createreversegroup', 'job_createreverse', 'tool_capscheduler');
        }

        // Schedule.
        $mform->addElement('header', 'schedule', get_string('job_schedule', 'tool_capscheduler'));
        $mform->setExpanded('schedule');

        $types = [
            job::SCHEDULE_NONE => get_string('job_scheduletype_none', 'tool_capscheduler'),
            job::SCHEDULE_INTERVAL => get_string('job_scheduletype_interval', 'tool_capscheduler'),
            job::SCHEDULE_LIST => get_string('job_scheduletype_list', 'tool_capscheduler'),
        ];
        $mform->addElement('select', 'scheduletype', get_string('job_scheduletype', 'tool_capscheduler'), $types);
        $mform->addHelpButton('scheduletype', 'job_scheduletype', 'tool_capscheduler');

        // Interval: every n days at a time of day, from the start date up to an optional end date.
        $mform->addElement('text', 'intervaldays', get_string('job_intervaldays', 'tool_capscheduler'), ['size' => 4]);
        $mform->addHelpButton('intervaldays', 'job_intervaldays', 'tool_capscheduler');
        $mform->hideIf('intervaldays', 'scheduletype', 'neq', job::SCHEDULE_INTERVAL);

        $hours = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $hours[$hour] = sprintf('%02d', $hour);
        }
        $minutes = [];
        for ($minute = 0; $minute < 60; $minute += 5) {
            $minutes[$minute] = sprintf('%02d', $minute);
        }
        $mform->addGroup([
            $mform->createElement('select', 'intervalhour', '', $hours),
            $mform->createElement('select', 'intervalminute', '', $minutes),
        ], 'intervaltimegroup', get_string('job_intervaltime', 'tool_capscheduler'), ' : ', false);
        $mform->hideIf('intervaltimegroup', 'scheduletype', 'neq', job::SCHEDULE_INTERVAL);

        $mform->addElement('date_selector', 'startdate', get_string('job_startdate', 'tool_capscheduler'));
        $mform->hideIf('startdate', 'scheduletype', 'neq', job::SCHEDULE_INTERVAL);

        $mform->addElement('date_selector', 'enddate', get_string('job_enddate', 'tool_capscheduler'), ['optional' => true]);
        $mform->hideIf('enddate', 'scheduletype', 'neq', job::SCHEDULE_INTERVAL);

        // Fixed run times: repeated date and time fields, empty ones are ignored when saving.
        $repeats = $this->repeat_elements(
            [
                $mform->createElement(
                    'date_time_selector',
                    'runtimes',
                    get_string('job_runtime', 'tool_capscheduler'),
                    ['optional' => true, 'step' => 5]
                ),
            ],
            max(3, count($job->get_runtimes()) + 1),
            ['runtimes' => ['hideif' => ['scheduletype', 'neq', job::SCHEDULE_LIST]]],
            'runtimes_repeats',
            'runtimes_add',
            2,
            get_string('job_runtimes_add', 'tool_capscheduler'),
            true
        );
        $mform->hideIf('runtimes_add', 'scheduletype', 'neq', job::SCHEDULE_LIST);
        $mform->addHelpButton('runtimes[0]', 'job_runtimes', 'tool_capscheduler');

        // The date and time selector disables its fields by its own name, which
        // repeat_elements() changes afterwards. So the rule is set again per field.
        for ($i = 0; $i < $repeats; $i++) {
            $mform->disabledIf("runtimes[$i]", "runtimes[$i][enabled]", 'notchecked');
        }

        // Archived jobs, and all jobs for users who are no site administrators, can only be viewed:
        // all fields are frozen and the only button leads back.
        if (access::is_readonly($job->get('id') ? $job : null)) {
            $mform->hardFreezeAllVisibleExcept([]);
            $mform->addGroup([
                $mform->createElement('cancel', 'cancel', get_string('back')),
            ], 'buttonar', '', [' '], false);
            $mform->closeHeaderBefore('buttonar');
            $mform->set_sticky_footer('buttonar');
            return;
        }

        // Buttons in the sticky footer: save and stay, save and return to the job list, cancel.
        $mform->addGroup([
            $mform->createElement('submit', 'submitbutton', get_string('savechanges')),
            $mform->createElement('submit', 'saveandreturn', get_string('savechangesandreturn'), null, false),
            $mform->createElement('cancel'),
        ], 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
        $mform->set_sticky_footer('buttonar');
    }

    /**
     * Get the job being edited.
     *
     * Wrapper around get_persistent() that returns the exact type, because
     * the form is always used with a job.
     *
     * @return job The job being edited (new or existing).
     * @throws \coding_exception If the form is used with another persistent.
     */
    protected function get_job(): job {
        $job = $this->get_persistent();
        if (!$job instanceof job) {
            throw new \coding_exception('job_form must be used with a job persistent.');
        }
        return $job;
    }

    /**
     * Get the default data of the form.
     *
     * The time of an interval is stored in seconds after midnight and split
     * into hour and minute for the form (default 08:00). An empty start date
     * defaults to today, an empty interval to one day. The fixed run times
     * come from their own table.
     *
     * @return \stdClass Default data of the form.
     */
    protected function get_default_data() {
        $data = parent::get_default_data();
        $job = $this->get_job();

        $time = $job->get('intervaltime') ?? 8 * HOURSECS;
        $data->intervalhour = intdiv($time, HOURSECS);
        $data->intervalminute = intdiv($time % HOURSECS, MINSECS);
        if (empty($data->intervaldays)) {
            $data->intervaldays = 1;
        }
        if (empty($data->startdate)) {
            $data->startdate = time();
        }
        $data->runtimes = $job->get_runtimes();
        $data->recipients = $job->get_recipient_ids();
        return $data;
    }

    /**
     * Additional validation: a list schedule needs at least one run time, own recipients at least one recipient.
     *
     * The maximum delay (own or global) must not be shorter than the interval
     * of the scheduled task, otherwise the job would never run.
     *
     * @param \stdClass $data Submitted data, already converted by {@see self::convert_fields()}.
     * @param array $files Submitted files.
     * @param array $errors Errors found so far.
     * @return array Additional errors.
     */
    protected function extra_validation($data, $files, array &$errors) {
        $newerrors = [];
        if ((int) $data->scheduletype === job::SCHEDULE_LIST && !array_filter($data->runtimes ?? [])) {
            $newerrors['runtimes[0]'] = get_string('error_runtimes', 'tool_capscheduler');
        }
        if ((int) $data->recipientmode !== job::RECIPIENTS_GLOBAL && !array_filter($data->recipients ?? [])) {
            $newerrors['recipients'] = get_string('error_recipients', 'tool_capscheduler');
        }
        $interval = scheduler::get_task_interval();
        $maxdelay = !empty($data->maxdelay) ? (int) $data->maxdelay : (int) get_config('tool_capscheduler', 'maxdelay');
        if ($interval !== null && $maxdelay < $interval) {
            $newerrors['maxdelay'] = get_string('error_maxdelaytask', 'tool_capscheduler', format_time($interval));
        }
        return $newerrors;
    }

    /**
     * Convert the submitted data before it is passed to the persistent.
     *
     * The duration element returns 0 when its checkbox is not ticked. The job
     * stores null in that case, which means "use the global setting".
     * The folder selection returns 0 for "No folder", which is stored as null.
     *
     * Of the schedule only the fields of the chosen type are kept; hour and
     * minute of an interval are combined to seconds after midnight. With the
     * global recipients, the list of recipients of the job is cleared.
     *
     * @param \stdClass $data Submitted form data.
     * @return \stdClass Data for the persistent.
     */
    protected static function convert_fields(\stdClass $data) {
        $data = parent::convert_fields($data);
        if (empty($data->maxdelay)) {
            $data->maxdelay = null;
        }
        if (empty($data->folderid)) {
            $data->folderid = null;
        }

        // Only the fields of the chosen schedule type are kept, all others are cleared.
        $scheduletype = (int) ($data->scheduletype ?? job::SCHEDULE_NONE);
        if ($scheduletype === job::SCHEDULE_INTERVAL) {
            $data->intervaltime = ($data->intervalhour ?? 0) * HOURSECS + ($data->intervalminute ?? 0) * MINSECS;
            if (empty($data->enddate)) {
                $data->enddate = null;
            }
        } else {
            $data->intervaldays = null;
            $data->intervaltime = null;
            $data->startdate = null;
            $data->enddate = null;
        }
        if ($scheduletype !== job::SCHEDULE_LIST) {
            $data->runtimes = [];
        }
        unset($data->intervalhour, $data->intervalminute);

        if ((int) ($data->recipientmode ?? job::RECIPIENTS_GLOBAL) === job::RECIPIENTS_GLOBAL) {
            $data->recipients = [];
        }
        return $data;
    }

    /**
     * Get the note about the global recipients, shown below the selection of the recipient mode.
     *
     * Names the users who get the notifications by the plugin setting. Users
     * who may change the setting get a link to it.
     *
     * @return string HTML of the note.
     */
    protected function get_global_recipients_note(): string {
        $setting = get_string('job_recipients_setting', 'tool_capscheduler');
        if (has_capability('moodle/site:config', \context_system::instance())) {
            $url = new \moodle_url('/admin/settings.php', ['section' => 'tool_capscheduler_settings']);
            $setting = html_writer::link($url, $setting);
        }
        $a = (object) [
            'setting' => $setting,
            'names' => s(implode(', ', array_map('fullname', notifier::get_recipients()))),
        ];
        $key = notifier::uses_all_admins() ? 'job_recipients_globalall' : 'job_recipients_global';
        return html_writer::span(get_string($key, 'tool_capscheduler', $a), 'text-muted');
    }

    /**
     * Get the options of the list of recipients.
     *
     * These are the users who can be selected ({@see notifier::get_eligible_users()}).
     * Selected users who can no longer be notified are added with a note, so
     * they are shown and can be removed.
     *
     * @return string[] Names of the users, keyed by ID.
     */
    protected function get_recipient_options(): array {
        $options = array_map('fullname', notifier::get_eligible_users());
        $job = $this->get_job();
        if (!$job->get('id')) {
            return $options;
        }
        foreach ($job->get_recipient_ids() as $userid) {
            if (isset($options[$userid])) {
                continue;
            }
            $user = \core_user::get_user($userid);
            $name = $user ? fullname($user) : '#' . $userid;
            $options[$userid] = $name . ' ' . get_string('job_recipients_invalid', 'tool_capscheduler');
        }
        return $options;
    }
}
