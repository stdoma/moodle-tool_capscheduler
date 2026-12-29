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

namespace tool_capscheduler\local;

use core\persistent;
use lang_string;
use stdClass;
use tool_capscheduler\event;

/**
 * A scheduled capability job.
 *
 * A job applies one or more rules (role, capability, permission) to one or
 * more targets (course categories or courses), at scheduled times or on demand.
 *
 * The class is based on {@see persistent}, which provides loading, saving,
 * validation and the automatic fields timecreated, timemodified and
 * usermodified. On top of that it enforces the activation rules of the plugin:
 *
 * - A newly created job is always inactive.
 * - Any change to the configuration of a job deactivates it, so that an
 *   administrator has to review and activate it again manually.
 * - Fields that the plugin changes itself while running (see
 *   {@see self::RUNTIME_FIELDS}) do not deactivate the job.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job extends persistent {
    /** @var string Database table of this persistent. */
    const TABLE = 'tool_capscheduler_job';

    /** @var int Schedule type: no schedule, the job only runs when started manually. */
    const SCHEDULE_NONE = 0;

    /** @var int Schedule type: every n days at a fixed time between start and end date. */
    const SCHEDULE_INTERVAL = 1;

    /** @var int Schedule type: a list of fixed run times (table tool_capscheduler_schedule). */
    const SCHEDULE_LIST = 2;

    /** @var int Pre-warning: use the global plugin setting. */
    const WARN_GLOBAL = 0;

    /** @var int Pre-warning: always send for this job. */
    const WARN_ON = 1;

    /** @var int Pre-warning: never send for this job. */
    const WARN_OFF = 2;

    /** @var int Notification recipients: the global ones of the plugin settings. */
    const RECIPIENTS_GLOBAL = 0;

    /** @var int Notification recipients: the recipients of the job in addition to the global ones. */
    const RECIPIENTS_ADD = 1;

    /** @var int Notification recipients: only the recipients of the job, instead of the global ones. */
    const RECIPIENTS_REPLACE = 2;

    /**
     * Fields that may change without deactivating the job.
     *
     * These fields are either managed by persistent itself (id, time and user
     * fields), only organise the job (folder) or are updated by the plugin
     * while a job is running (state and scheduling information). All other
     * fields belong to the configuration of the job, and changing them
     * deactivates it in {@see self::before_update()}.
     *
     * @var string[]
     */
    const RUNTIME_FIELDS = [
        'id', 'folderid', 'enabled', 'archived', 'nextrun', 'lastrun', 'warnsentfor',
        'timecreated', 'timemodified', 'usermodified',
    ];

    /**
     * Fields of the schedule.
     *
     * A change of them, or of the fixed run times, is logged as a change of
     * the schedule; changes of the other fields as a change of the job.
     *
     * @var string[]
     */
    const SCHEDULE_FIELDS = ['scheduletype', 'intervaldays', 'intervaltime', 'startdate', 'enddate', 'maxdelay'];

    /** @var bool Whether before_update() deactivated the job because of a change, for the event in after_update(). */
    private $deactivatedbychange = false;

    /** @var stdClass|null Record of the job while it is deleted, for the event in after_delete(). */
    private $deletedrecord = null;

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of a job.
     *
     * Every database field except id, timecreated, timemodified and
     * usermodified is described here. Properties without a default value are
     * required. 'choices' restricts a property to a fixed set of values, which
     * is validated automatically before saving.
     *
     * @return array Property definitions as expected by {@see persistent}.
     */
    protected static function define_properties(): array {
        return [
            // Folder the job belongs to. Null means the job is not in a folder.
            'folderid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Name shown in the job list.
            'name' => [
                'type' => PARAM_TEXT,
            ],
            // Optional description of what the job is for.
            'description' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'descriptionformat' => [
                'type' => PARAM_INT,
                'default' => FORMAT_HTML,
                'choices' => [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN],
            ],
            // Context level of all targets of this job. The system context is not allowed.
            'targetlevel' => [
                'type' => PARAM_INT,
                'choices' => [CONTEXT_COURSECAT, CONTEXT_COURSE],
            ],
            // Only enabled jobs are executed by the scheduled task.
            'enabled' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
            // Archived jobs never run and cannot be changed or undone; their history stays available for viewing.
            'archived' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
            'scheduletype' => [
                'type' => PARAM_INT,
                'default' => self::SCHEDULE_NONE,
                'choices' => [self::SCHEDULE_NONE, self::SCHEDULE_INTERVAL, self::SCHEDULE_LIST],
            ],
            // Interval schedule: run every n days ...
            'intervaldays' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // ... at this time of day, in seconds after midnight (site timezone).
            'intervaltime' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Interval schedule: first and last day (Unix timestamps).
            'startdate' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'enddate' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Next and last scheduled run, maintained by the plugin.
            'nextrun' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'lastrun' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Maximum delay in seconds. Null means: use the global setting.
            'maxdelay' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'warnmode' => [
                'type' => PARAM_INT,
                'default' => self::WARN_GLOBAL,
                'choices' => [self::WARN_GLOBAL, self::WARN_ON, self::WARN_OFF],
            ],
            // Run time the last pre-warning was sent for, prevents duplicate warnings.
            'warnsentfor' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            // Notification recipients: global, the recipients of the job in addition, or only them.
            'recipientmode' => [
                'type' => PARAM_INT,
                'default' => self::RECIPIENTS_GLOBAL,
                'choices' => [self::RECIPIENTS_GLOBAL, self::RECIPIENTS_ADD, self::RECIPIENTS_REPLACE],
            ],
            // Create an inactive reverse job after the next successful run, see reverse::create_if_requested().
            // Switched off automatically when the reverse job was created.
            'createreverse' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
            // Set if this job is the reverse job of another job (the original); 0 if the original was deleted.
            'reverseofjobid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
        ];
    }

    /**
     * Validate the folder: empty means "no folder", otherwise the folder must exist.
     *
     * @param int|null $value ID of the folder, null for none.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_folderid($value) {
        if (empty($value)) {
            return true;
        }
        if (!folder::record_exists($value)) {
            return new lang_string('error_folderinvalid', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the name.
     *
     * Called automatically by persistent before saving. A name consisting
     * only of whitespace is rejected.
     *
     * @param string $value The name to validate.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_name($value) {
        if (trim($value) === '') {
            return new lang_string('error_nameempty', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the interval in days.
     *
     * Only relevant for the schedule type {@see self::SCHEDULE_INTERVAL}: the
     * interval must then be at least one day. For other schedule types the
     * value is ignored.
     *
     * @param int|null $value The interval in days.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_intervaldays($value) {
        if ($this->raw_get('scheduletype') == self::SCHEDULE_INTERVAL && (empty($value) || $value < 1)) {
            return new lang_string('error_intervaldays', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the time of day of an interval schedule.
     *
     * The time is stored in seconds after midnight in the site timezone and
     * must be between 0 (00:00) and 86399 (23:59:59). For other schedule types
     * the value is ignored.
     *
     * @param int|null $value Seconds after midnight.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_intervaltime($value) {
        if ($this->raw_get('scheduletype') != self::SCHEDULE_INTERVAL) {
            return true;
        }
        if ($value === null || $value < 0 || $value >= DAYSECS) {
            return new lang_string('error_intervaltime', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the start date of an interval schedule.
     *
     * An interval schedule needs a start date: the first run is on this day
     * at the time of the schedule. For other schedule types the value is ignored.
     *
     * @param int|null $value The start date as Unix timestamp.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_startdate($value) {
        if ($this->raw_get('scheduletype') == self::SCHEDULE_INTERVAL && empty($value)) {
            return new lang_string('error_startdate', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the end date.
     *
     * If both a start and an end date are set, the end date must be after the
     * start date. An empty end date means the schedule has no end.
     *
     * @param int|null $value The end date as Unix timestamp.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_enddate($value) {
        $start = $this->raw_get('startdate');
        if ($value !== null && $start !== null && $value <= $start) {
            return new lang_string('error_enddate', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Hooks of persistent, in the order they are called when saving or deleting.

    /**
     * Hook called by persistent before a new job is inserted.
     *
     * Forces every new job to be inactive, regardless of the data passed in.
     * This also covers duplicated and imported jobs, because both are created
     * as new records.
     *
     * The next run is calculated from the schedule, see {@see self::calculate_nextrun()}.
     */
    protected function before_create() {
        $this->raw_set('enabled', 0);
        $this->raw_set('nextrun', $this->calculate_nextrun(time()));
    }

    /**
     * Hook called by persistent before an existing job is updated.
     *
     * Compares the new values with the record currently stored in the
     * database. If any configuration field has changed (everything not listed
     * in {@see self::RUNTIME_FIELDS}), the job is deactivated. Activating a job
     * on its own is therefore possible, but activating and changing it in the
     * same save leaves it inactive.
     *
     * An archived job can only be viewed: changing its configuration is
     * rejected. Archiving and restoring only change runtime fields and are
     * therefore always possible.
     *
     * The next run is only calculated again if the schedule changes or the job
     * is activated. Otherwise it is left to the scheduled task
     * ({@see scheduler}): a due run must not get lost because the job was
     * saved in the meantime, e.g. moved to another folder.
     *
     * @throws \moodle_exception If the configuration of an archived job is changed.
     */
    protected function before_update() {
        global $DB;

        $current = $DB->get_record(self::TABLE, ['id' => $this->get('id')], '*', MUST_EXIST);
        $changed = self::get_changed_fields($current, $this->to_record());

        // The next run is a runtime field and does not deactivate the job.
        $activated = !$current->enabled && $this->get('enabled');
        if ($activated || array_intersect($changed, self::SCHEDULE_FIELDS)) {
            $this->raw_set('nextrun', $this->calculate_nextrun(time()));
        }

        if (!$changed) {
            return;
        }
        if ($current->archived && $this->get('archived')) {
            throw new \moodle_exception('error_jobarchived', 'tool_capscheduler');
        }
        $this->raw_set('enabled', 0);
        $this->deactivatedbychange = (bool) $current->enabled;
    }

    /**
     * Hook called by persistent after a job was updated.
     *
     * Logs the deactivation if before_update() deactivated an active job
     * because of a change.
     *
     * @param bool $result Whether the update was successful.
     */
    protected function after_update($result) {
        if ($result && $this->deactivatedbychange) {
            event\job_deactivated::create_for_job($this->get('id'), ['manual' => false])->trigger();
        }
        $this->deactivatedbychange = false;
    }

    /**
     * Hook called by persistent before a job is deleted.
     *
     * Only archived jobs can be deleted. Targets, patterns, rules, entries of a
     * reverse job, fixed run times, additional recipients and the history (runs with
     * their changes) are deleted with the job. Without the job the history
     * could not be shown anymore; who changed what stays traceable in the
     * Moodle logs. Reverse jobs of this job stay; they are marked as reverse
     * jobs of a deleted job (reverseofjobid 0).
     *
     * The content is deleted directly in the database, because the persistents
     * of targets and rules do not allow changes to archived jobs.
     *
     * @throws \moodle_exception If the job is not archived.
     */
    protected function before_delete() {
        global $DB;

        if (!$this->get('archived')) {
            throw new \moodle_exception('error_jobnotarchived', 'tool_capscheduler');
        }
        // Persistent resets the ID before after_delete(), so the record is kept for the event.
        $this->deletedrecord = $this->to_record();
        $params = ['jobid' => $this->get('id')];
        // The changes first, they belong to the runs of the job.
        $DB->delete_records_select(change::TABLE, 'runid IN (SELECT id FROM {' . run::TABLE . '} WHERE jobid = :jobid)', $params);
        $tables = [
            target::TABLE, pattern::TABLE, rule::TABLE, reverse::TABLE, run::TABLE, 'tool_capscheduler_schedule',
            'tool_capscheduler_recipient',
        ];
        foreach ($tables as $table) {
            $DB->delete_records($table, $params);
        }
        $DB->set_field(self::TABLE, 'reverseofjobid', 0, ['reverseofjobid' => $this->get('id')]);
    }

    /**
     * Hook called by persistent after a job was deleted: logs the deletion.
     *
     * @param bool $result Whether the job was deleted.
     */
    protected function after_delete($result) {
        if ($result && $this->deletedrecord) {
            $event = event\job_deleted::create_for_job($this->deletedrecord->id);
            $event->add_record_snapshot(self::TABLE, $this->deletedrecord);
            $event->trigger();
        }
        $this->deletedrecord = null;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Reverse jobs.

    /**
     * Check whether the job is a reverse job, see {@see reverse}.
     *
     * @return bool True if the job is a reverse job, also if its original was deleted.
     */
    public function is_reverse(): bool {
        return $this->get('reverseofjobid') !== null;
    }

    /**
     * Get the reverse jobs created from this job.
     *
     * @return self[] The reverse jobs, the newest first.
     */
    public function get_reverse_jobs(): array {
        if (!$this->get('id')) {
            return [];
        }
        return array_values(self::get_records(['reverseofjobid' => $this->get('id')], 'timecreated', 'DESC'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // State of the job: content, activation and archive.

    /**
     * Check whether the job already has targets, patterns or rules, or entries if it is a reverse job.
     *
     * Used to lock the target level in the job form: once targets, patterns or
     * rules exist, they are bound to the chosen level, so it must not change.
     *
     * @return bool True if at least one target, pattern, rule or entry exists.
     */
    public function has_targets_or_rules(): bool {
        global $DB;

        $params = ['jobid' => $this->get('id')];
        return $DB->record_exists(target::TABLE, $params)
            || $DB->record_exists(pattern::TABLE, $params)
            || $DB->record_exists(rule::TABLE, $params)
            || $DB->record_exists(reverse::TABLE, $params);
    }

    /**
     * Check whether the job can be activated.
     *
     * A job needs at least one target or pattern and one rule, a reverse job at least
     * one entry, otherwise there is nothing to change, and a schedule with an
     * upcoming run, otherwise it would never run automatically. Archived jobs
     * cannot be activated; they must be restored first.
     *
     * @return bool True if the job can be activated.
     */
    public function can_activate(): bool {
        global $DB;

        $params = ['jobid' => $this->get('id')];
        if ($this->is_reverse()) {
            $content = $DB->record_exists(reverse::TABLE, $params);
        } else {
            $hastargets = $DB->record_exists(target::TABLE, $params) || $DB->record_exists(pattern::TABLE, $params);
            $content = $hastargets && $DB->record_exists(rule::TABLE, $params);
        }
        return !$this->get('archived') && $content && $this->calculate_nextrun(time()) !== null;
    }

    /**
     * Activate the job.
     *
     * Only the field enabled changes, which is a runtime field, so
     * before_update() keeps the job active.
     *
     * @throws \moodle_exception If the job cannot be activated, see {@see self::can_activate()}.
     */
    public function activate(): void {
        if (!$this->can_activate()) {
            throw new \moodle_exception('error_cannotactivate', 'tool_capscheduler');
        }
        $this->set('enabled', 1);
        $this->update();
        event\job_activated::create_for_job($this->get('id'))->trigger();
    }

    /**
     * Deactivate a job directly in the database.
     *
     * Used by hand (job list), and when something that belongs to the job but
     * is stored in another table changes, e.g. one of its targets, rules or
     * recipients. The job does not need to be loaded for this, and
     * timemodified is left unchanged. Only an active job is deactivated and
     * logged; for an inactive job nothing happens. Also used after several
     * failed runs in a row, see {@see run_problem::deactivate_if_failing()}.
     *
     * @param int $jobid ID of the job to deactivate.
     * @param bool $manual True if deactivated by hand, false if deactivated by a change or by failures.
     * @param int $failures Number of failed runs in a row that led to the deactivation; 0 if not because of failures.
     */
    public static function deactivate(int $jobid, bool $manual = false, int $failures = 0): void {
        global $DB;

        if (!$DB->get_field(self::TABLE, 'enabled', ['id' => $jobid])) {
            return;
        }
        $DB->set_field(self::TABLE, 'enabled', 0, ['id' => $jobid]);
        $other = ['manual' => $manual] + ($failures ? ['failures' => $failures] : []);
        event\job_deactivated::create_for_job($jobid, $other)->trigger();
    }

    /**
     * Move the job to the archive. An archived job is always inactive.
     */
    public function archive(): void {
        $this->set('enabled', 0);
        $this->set('archived', 1);
        $this->update();
        event\job_archived::create_for_job($this->get('id'))->trigger();
    }

    /**
     * Move the job back from the archive to the job list.
     *
     * The job stays inactive and has to be activated again on purpose.
     */
    public function restore(): void {
        $this->set('archived', 0);
        $this->update();
        event\job_restored::create_for_job($this->get('id'))->trigger();
    }

    /**
     * Create a copy of the job with its targets, patterns, rules and run times.
     *
     * The copy is named "Copy of ..." and stays in the same folder. Like every
     * new job it is inactive; it is never archived and never a reverse job.
     * Reverse jobs cannot be duplicated: their entries belong to one run of
     * their original.
     * Runtime fields (last run, pre-warning) are not copied, and the next run
     * is calculated again from the schedule. Targets whose category or course
     * no longer exists are left out.
     *
     * @return self The saved copy.
     * @throws \moodle_exception If the job is a reverse job.
     */
    public function duplicate(): self {
        global $DB;

        if ($this->is_reverse()) {
            throw new \moodle_exception('error_reverseduplicate', 'tool_capscheduler');
        }

        // The copy starts inactive and outside the archive, without the runtime values of the original
        // (last and next run, pre-warning), and it is never a reverse job, even if the original is one.
        $record = $this->to_record();
        unset($record->id, $record->timecreated, $record->timemodified, $record->usermodified);
        $name = get_string('job_copyname', 'tool_capscheduler', $this->get('name'));
        $record->name = \core_text::substr($name, 0, 255);
        $record->enabled = 0;
        $record->archived = 0;
        $record->reverseofjobid = null;
        $record->nextrun = null;
        $record->lastrun = null;
        $record->warnsentfor = null;

        $transaction = $DB->start_delegated_transaction();
        $copy = new self(0, $record);
        $copy->create();

        // Targets whose course category or course was deleted in Moodle are not copied.
        $contextids = [];
        foreach (target::get_records(['jobid' => $this->get('id')]) as $target) {
            if ($target->get_context()) {
                $contextids[] = (int) $target->get('contextid');
            }
        }
        if ($contextids) {
            target::add_to_job($copy->get('id'), $contextids);
        }
        foreach (pattern::get_records(['jobid' => $this->get('id')], 'id') as $pattern) {
            (new pattern(0, (object) [
                'jobid' => $copy->get('id'),
                'field' => $pattern->get('field'),
                'pattern' => $pattern->get('pattern'),
            ]))->create();
        }
        $permissions = [];
        foreach (rule::get_records(['jobid' => $this->get('id')]) as $rule) {
            $permissions[$rule->get('roleid')][$rule->get('capability')] = (int) $rule->get('permission');
        }
        foreach ($permissions as $roleid => $rolepermissions) {
            rule::save_for_role($copy->get('id'), $roleid, $rolepermissions);
        }
        $runtimes = $this->get_runtimes();
        if ($runtimes) {
            $copy->set_runtimes($runtimes);
        }
        $recipients = $this->get_recipient_ids();
        if ($recipients) {
            $copy->set_recipients($recipients);
        }
        $transaction->allow_commit();
        event\job_duplicated::create_for_job($copy->get('id'), ['sourceid' => $this->get('id')])->trigger();

        // Adding targets and rules deactivates the copy in the database; it is inactive anyway.
        return new self($copy->get('id'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Schedule.

    /**
     * Calculate the next run of the job after the given time.
     *
     * - No schedule: there is no next run.
     * - Interval: see {@see self::next_interval_run()}.
     * - List: the earliest fixed run time after $now (table tool_capscheduler_schedule).
     *
     * Whether the job is active does not matter here: the scheduled task only
     * runs active jobs, but the next run is shown for all jobs. When the next
     * run is stored, see {@see self::before_update()}.
     *
     * @param int $now The time to start from, usually the current time.
     * @return int|null The next run as Unix timestamp, or null if there is none.
     */
    public function calculate_nextrun(int $now): ?int {
        global $DB;

        switch ((int) $this->get('scheduletype')) {
            case self::SCHEDULE_INTERVAL:
                if (!$this->get('startdate') || !$this->get('intervaldays') || $this->get('intervaltime') === null) {
                    return null;
                }
                return self::next_interval_run(
                    (int) $this->get('startdate'),
                    $this->get('enddate') ? (int) $this->get('enddate') : null,
                    (int) $this->get('intervaldays'),
                    (int) $this->get('intervaltime'),
                    $now
                );
            case self::SCHEDULE_LIST:
                if (!$this->get('id')) {
                    return null;
                }
                $next = $DB->get_field_select(
                    'tool_capscheduler_schedule',
                    'MIN(runtime)',
                    'jobid = ? AND runtime > ?',
                    [$this->get('id'), $now]
                );
                return $next ? (int) $next : null;
            default:
                return null;
        }
    }

    /**
     * Calculate the next run of an interval schedule after the given time.
     *
     * The first run is on the start date at the time of day, the following
     * runs every $days days at the same time. All dates and times are in the
     * timezone of the site, so 08:00 stays 08:00 when the clocks change. The
     * end date includes its day: a run on the end date still takes place.
     *
     * @param int $startdate First day (Unix timestamp, any time on that day).
     * @param int|null $enddate Last day (Unix timestamp, any time on that day), or null for no end.
     * @param int $days Interval in days, at least 1.
     * @param int $time Time of day in seconds after midnight.
     * @param int $now The time to start from; the result is always after it.
     * @return int|null The next run as Unix timestamp, or null if the schedule has ended.
     */
    public static function next_interval_run(int $startdate, ?int $enddate, int $days, int $time, int $now): ?int {
        $timezone = \core_date::get_server_timezone_object();
        $hours = intdiv($time, HOURSECS);
        $minutes = intdiv($time % HOURSECS, MINSECS);

        // Jump close to $now in whole intervals, then step forward until the run is after $now.
        $start = (new \DateTimeImmutable('@' . $startdate))->setTimezone($timezone)->setTime(0, 0);
        $today = (new \DateTimeImmutable('@' . $now))->setTimezone($timezone)->setTime(0, 0);
        $daysbetween = (int) $start->diff($today)->format('%r%a');
        $steps = $daysbetween > 0 ? intdiv($daysbetween, $days) : 0;

        $run = $start->modify('+' . ($steps * $days) . ' days')->setTime($hours, $minutes);
        while ($run->getTimestamp() <= $now) {
            $run = $run->modify('+' . $days . ' days')->setTime($hours, $minutes);
        }

        if ($enddate !== null) {
            $end = (new \DateTimeImmutable('@' . $enddate))->setTimezone($timezone)->setTime(23, 59, 59);
            if ($run > $end) {
                return null;
            }
        }
        return $run->getTimestamp();
    }

    /**
     * Get the fixed run times of the job (schedule type list).
     *
     * @return int[] Run times as Unix timestamps, earliest first.
     */
    public function get_runtimes(): array {
        global $DB;

        if (!$this->get('id')) {
            return [];
        }
        $runtimes = $DB->get_fieldset_sql(
            'SELECT runtime FROM {tool_capscheduler_schedule} WHERE jobid = ? ORDER BY runtime',
            [$this->get('id')]
        );
        return array_map('intval', $runtimes);
    }

    /**
     * Replace the fixed run times of the job.
     *
     * Empty values and duplicates are ignored. If the list really changes, this
     * is a change of the configuration: the job is deactivated, like in
     * {@see self::before_update()}. Afterwards the next run is calculated again.
     *
     * @param int[] $runtimes Run times as Unix timestamps, in any order.
     * @throws \coding_exception If the job has not been saved yet.
     * @throws \moodle_exception If the job is archived and the list changes.
     */
    public function set_runtimes(array $runtimes): void {
        global $DB;

        if (!$this->get('id')) {
            throw new \coding_exception('The job must be saved before its run times can be set.');
        }
        $runtimes = array_values(array_unique(array_filter(array_map('intval', $runtimes))));
        sort($runtimes);
        if ($runtimes === $this->get_runtimes()) {
            return;
        }
        if ($this->get('archived')) {
            throw new \moodle_exception('error_jobarchived', 'tool_capscheduler');
        }

        $jobid = $this->get('id');
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('tool_capscheduler_schedule', ['jobid' => $jobid]);
        foreach ($runtimes as $runtime) {
            $DB->insert_record('tool_capscheduler_schedule', (object) ['jobid' => $jobid, 'runtime' => $runtime]);
        }
        $transaction->allow_commit();

        // A change of the run times is a change of the configuration.
        self::deactivate($jobid);
        $this->raw_set('enabled', 0);

        $nextrun = $this->calculate_nextrun(time());
        $DB->set_field(self::TABLE, 'nextrun', $nextrun, ['id' => $jobid]);
        $this->raw_set('nextrun', $nextrun);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Notification recipients of the job.

    /**
     * Get the IDs of the users selected as notification recipients of the job.
     *
     * Whether they are used, and whether in addition to the global recipients
     * or instead of them, depends on recipientmode; which of them can still
     * be notified is decided by {@see notifier::get_recipients()}.
     *
     * @return int[] User IDs, ascending.
     */
    public function get_recipient_ids(): array {
        global $DB;

        if (!$this->get('id')) {
            return [];
        }
        $userids = $DB->get_fieldset_sql(
            'SELECT userid FROM {tool_capscheduler_recipient} WHERE jobid = ? ORDER BY userid',
            [$this->get('id')]
        );
        return array_map('intval', $userids);
    }

    /**
     * Replace the notification recipients of the job.
     *
     * Empty values and duplicates are ignored. If the list really changes, this
     * is a change of the configuration: the job is deactivated, like in
     * {@see self::set_runtimes()}.
     *
     * @param int[] $userids User IDs, in any order.
     * @throws \coding_exception If the job has not been saved yet.
     * @throws \moodle_exception If the job is archived and the list changes.
     */
    public function set_recipients(array $userids): void {
        global $DB;

        if (!$this->get('id')) {
            throw new \coding_exception('The job must be saved before its recipients can be set.');
        }
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        sort($userids);
        if ($userids === $this->get_recipient_ids()) {
            return;
        }
        if ($this->get('archived')) {
            throw new \moodle_exception('error_jobarchived', 'tool_capscheduler');
        }

        $jobid = $this->get('id');
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('tool_capscheduler_recipient', ['jobid' => $jobid]);
        foreach ($userids as $userid) {
            $DB->insert_record('tool_capscheduler_recipient', (object) ['jobid' => $jobid, 'userid' => $userid]);
        }
        $transaction->allow_commit();

        // A change of the recipients is a change of the configuration.
        self::deactivate($jobid);
        $this->raw_set('enabled', 0);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Get the fields whose values differ between two records of a job.
     *
     * Used to decide whether a change deactivates the job (without the
     * runtime fields, {@see self::before_update()}) and which changes are
     * logged on the settings page of the job.
     *
     * @param stdClass $old Record before the change, e.g. from the database.
     * @param stdClass $new Record after the change.
     * @param string[] $ignore Fields that are not compared.
     * @return string[] Names of the changed fields.
     */
    public static function get_changed_fields(stdClass $old, stdClass $new, array $ignore = self::RUNTIME_FIELDS): array {
        $fields = [];
        foreach ($new as $field => $value) {
            if (in_array($field, $ignore) || !property_exists($old, $field)) {
                continue;
            }
            if (self::normalise($old->$field) !== self::normalise($value)) {
                $fields[] = $field;
            }
        }
        return $fields;
    }

    /**
     * Normalise a field value for comparison.
     *
     * The database returns all values as strings, while the persistent may
     * hold booleans, integers or null. Without normalising, false would become
     * '' and never match the '0' from the database. Booleans are therefore
     * converted to 0/1 and null to an empty string before comparing.
     *
     * @param mixed $value The value from the database or the persistent.
     * @return string The value as comparable string.
     */
    private static function normalise($value): string {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return (string) (int) $value;
        }
        return (string) $value;
    }
}
