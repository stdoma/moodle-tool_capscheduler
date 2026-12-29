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

use DateTimeImmutable;
use DateTimeZone;
use stdClass;
use tool_capscheduler\event;

/**
 * Import of jobs from a file of {@see export}.
 *
 * The import works in three steps:
 * 1. {@see self::parse()} reads the file and checks its format and version.
 * 2. {@see self::analyse()} looks for the targets, roles and folders of every
 *    job on this site and collects errors and warnings. The result is shown
 *    as preview before anything is saved.
 * 3. {@see self::create_job()} saves a job from its analysis, with the
 *    targets and rules that were found. Imported jobs are always inactive,
 *    like every new job.
 *
 * Targets are searched by ID number first, then by their name along the path
 * of their parent categories (course categories) or by short name (courses).
 * Only on the site the file was exported from, the ID is used as last resort.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import {
    // ----------------------------------------------------------------------------------------------------------------
    // Reading the file.

    /**
     * Read the content of an export file.
     *
     * An unknown timezone is replaced by the timezone of this site.
     *
     * @param string $json Content of the file.
     * @return array Content of the file, see {@see export::build()}.
     * @throws \moodle_exception If the file is no export of this plugin, has an unknown version or no jobs.
     */
    public static function parse(string $json): array {
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['format'] ?? null) !== export::FORMAT || !is_array($data['jobs'] ?? null)) {
            throw new \moodle_exception('import_error_format', 'tool_capscheduler');
        }
        $version = (int) ($data['version'] ?? 0);
        if ($version < 1 || $version > export::VERSION) {
            throw new \moodle_exception('import_error_version', 'tool_capscheduler', '', $version);
        }
        if (!$data['jobs']) {
            throw new \moodle_exception('import_error_empty', 'tool_capscheduler');
        }
        if (!in_array($data['timezone'] ?? '', DateTimeZone::listIdentifiers(), true)) {
            $data['timezone'] = \core_date::get_server_timezone();
        }
        return $data;
    }

    /**
     * Whether the file was exported from this site.
     *
     * @param array $data Content of the file.
     * @return bool True if the address of the site is the same.
     */
    public static function is_same_site(array $data): bool {
        global $CFG;
        return ($data['site'] ?? '') === $CFG->wwwroot;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Analysis.

    /**
     * Analyse all jobs of a file.
     *
     * @param array $data Content of the file, from {@see self::parse()}.
     * @return stdClass[] Analysis per job, see {@see self::analyse_job()}, in the order of the file.
     */
    public static function analyse(array $data): array {
        $samesite = self::is_same_site($data);
        $result = [];
        foreach ($data['jobs'] as $job) {
            $result[] = self::analyse_job(is_array($job) ? $job : [], $data['timezone'], $samesite);
        }
        return $result;
    }

    /**
     * Analyse a job of the file.
     *
     * The result contains:
     * - name: name of the job
     * - record: properties of the job for {@see job}, without folder
     * - runtimes: fixed run times as Unix timestamps
     * - folder: folder of the file (name, description, descriptionformat) or null
     * - folderid: ID of an existing folder with the same name, or null
     * - targets: objects with label and contextid (null if not found)
     * - patterns: objects with label, field and pattern; field null if the pattern cannot be used
     * - rules: objects with label, roleid, capability and permission (roleid null if not usable)
     * - errors: reasons why the job cannot be imported
     * - warnings: things that are imported differently or not at all
     *
     * @param array $job Job of the file.
     * @param string $timezone Timezone of the dates and times in the file.
     * @param bool $samesite Whether the file was exported from this site.
     * @return stdClass Analysis of the job.
     */
    public static function analyse_job(array $job, string $timezone, bool $samesite): stdClass {
        $levels = ['coursecat' => CONTEXT_COURSECAT, 'course' => CONTEXT_COURSE];
        $warnmodes = ['global' => job::WARN_GLOBAL, 'on' => job::WARN_ON, 'off' => job::WARN_OFF];
        $name = self::clean_text($job['name'] ?? '');
        $level = $levels[$job['targetlevel'] ?? ''] ?? null;

        $result = (object) [
            'name' => $name,
            'record' => null,
            'runtimes' => [],
            'folder' => null,
            'folderid' => null,
            'targets' => [],
            'patterns' => [],
            'rules' => [],
            'errors' => [],
            'warnings' => [],
        ];

        if ($name === '') {
            $result->errors[] = get_string('import_error_name', 'tool_capscheduler');
        }
        if ($level === null) {
            $result->errors[] = get_string('import_error_targetlevel', 'tool_capscheduler');
        }
        if (!empty($job['reverseof'])) {
            $result->errors[] = get_string('import_error_reverse', 'tool_capscheduler');
        }
        if ($result->errors) {
            return $result;
        }

        if ($name !== '' && job::record_exists_select('name = ?', [$name])) {
            $result->warnings[] = get_string('import_warn_exists', 'tool_capscheduler');
        }

        // Folder: an existing folder with the same name is used, otherwise it can be created.
        $foldername = is_array($job['folder'] ?? null) ? self::clean_text($job['folder']['name'] ?? '') : '';
        if ($foldername !== '') {
            $result->folder = [
                'name' => $foldername,
                'description' => (string) ($job['folder']['description'] ?? ''),
                'descriptionformat' => (int) ($job['folder']['descriptionformat'] ?? FORMAT_HTML),
            ];
            $folder = folder::get_record(['name' => $result->folder['name']]);
            $result->folderid = $folder ? (int) $folder->get('id') : null;
        }

        // Schedule: if it cannot be read, the job is imported without schedule.
        $schedule = self::parse_schedule($job['schedule'] ?? [], $timezone);
        if ($schedule === null) {
            $result->warnings[] = get_string('import_warn_schedule', 'tool_capscheduler');
            $schedule = (object) ['fields' => ['scheduletype' => job::SCHEDULE_NONE], 'runtimes' => []];
        }
        $result->runtimes = $schedule->runtimes;

        $maxdelay = $job['maxdelay'] ?? null;
        $result->record = (object) array_merge([
            'name' => $name,
            'description' => (string) ($job['description'] ?? ''),
            'descriptionformat' => (int) ($job['descriptionformat'] ?? FORMAT_HTML),
            'targetlevel' => $level,
            'maxdelay' => $maxdelay === null ? null : max(0, (int) $maxdelay),
            'warnmode' => $warnmodes[$job['warnmode'] ?? 'global'] ?? job::WARN_GLOBAL,
            'createreverse' => !empty($job['createreverse']),
        ], $schedule->fields);

        // Targets.
        foreach ($job['targets'] ?? [] as $target) {
            if (!is_array($target)) {
                continue;
            }
            // The path of a category must be a list; a file edited by hand may contain something else.
            $target['path'] = is_array($target['path'] ?? null) ? $target['path'] : [];
            $contextid = ($target['type'] ?? '') === ($level === CONTEXT_COURSE ? 'course' : 'coursecat')
                ? self::find_target($target, $samesite)
                : null;
            $result->targets[] = (object) ['label' => self::target_label($target), 'contextid' => $contextid];
        }
        // Patterns are taken as they are; they find their targets on this site. A pattern can only be used if
        // its field fits the target level and it contains more than placeholders.
        $fields = pattern::get_field_options($level);
        foreach ($job['patterns'] ?? [] as $pattern) {
            if (!is_array($pattern)) {
                continue;
            }
            $field = (string) ($pattern['field'] ?? pattern::FIELD_IDNUMBER);
            $text = self::clean_text($pattern['pattern'] ?? '');
            $usable = isset($fields[$field]) && trim(str_replace(['*', '?'], '', $text)) !== '';
            $result->patterns[] = (object) [
                'label' => get_string('pattern_label', 'tool_capscheduler', (object) [
                    'pattern' => $text,
                    'field' => $fields[$field] ?? $field,
                ]),
                'field' => $usable ? $field : null,
                'pattern' => $text,
            ];
        }
        if (!array_filter(array_column($result->targets, 'contextid')) && !array_filter(array_column($result->patterns, 'field'))) {
            $result->warnings[] = get_string('import_warn_notarget', 'tool_capscheduler');
        }

        // Rules. A rule can only be imported if its role exists on this site (found by short name), the
        // capability exists at the target level and the permission is known; otherwise it is only listed.
        $capabilities = array_column(rule::get_capabilities($level), 'name', 'name');
        $permissions = ['inherit' => CAP_INHERIT, 'allow' => CAP_ALLOW, 'prevent' => CAP_PREVENT, 'prohibit' => CAP_PROHIBIT];
        foreach ($job['rules'] ?? [] as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $capability = (string) ($rule['capability'] ?? '');
            $permission = $permissions[$rule['permission'] ?? ''] ?? null;
            $roleid = self::find_role((string) ($rule['role'] ?? ''));
            $usable = $roleid !== null && isset($capabilities[$capability]) && $permission !== null;
            $result->rules[] = (object) [
                'label' => ($rule['role'] ?? '?') . ': ' . $capability . ' (' . ($rule['permission'] ?? '?') . ')',
                'roleid' => $usable ? $roleid : null,
                'capability' => $capability,
                'permission' => $permission,
            ];
        }
        return $result;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Saving.

    /**
     * Save a job from its analysis.
     *
     * The job is saved inactive, with the targets, patterns and rules that were found.
     * Everything is saved in one transaction.
     *
     * @param stdClass $analysis Analysis of the job, from {@see self::analyse_job()}, without errors.
     * @param int|null $folderid Folder of the job, null for none.
     * @return job The saved job.
     * @throws \coding_exception If the analysis has errors.
     */
    public static function create_job(stdClass $analysis, ?int $folderid): job {
        global $DB;

        if ($analysis->errors || !$analysis->record) {
            throw new \coding_exception('A job with errors cannot be imported.');
        }

        $transaction = $DB->start_delegated_transaction();
        $record = clone $analysis->record;
        $record->folderid = $folderid ?: null;
        $job = new job(0, $record);
        $job->create();

        $contextids = array_filter(array_column($analysis->targets, 'contextid'));
        if ($contextids) {
            target::add_to_job($job->get('id'), $contextids);
        }
        foreach ($analysis->patterns as $pattern) {
            if ($pattern->field !== null) {
                (new pattern(0, (object) [
                    'jobid' => $job->get('id'),
                    'field' => $pattern->field,
                    'pattern' => $pattern->pattern,
                ]))->create();
            }
        }
        $permissions = [];
        foreach ($analysis->rules as $rule) {
            if ($rule->roleid !== null) {
                $permissions[$rule->roleid][$rule->capability] = $rule->permission;
            }
        }
        foreach ($permissions as $roleid => $rolepermissions) {
            rule::save_for_role($job->get('id'), $roleid, $rolepermissions);
        }
        if ($analysis->runtimes) {
            $job->set_runtimes($analysis->runtimes);
        }
        $transaction->allow_commit();
        event\job_imported::create_for_job($job->get('id'))->trigger();

        // Adding targets and rules deactivates the job in the database; it is inactive anyway.
        return new job($job->get('id'));
    }

    /**
     * Create the folder of a job from its analysis.
     *
     * @param array $folder Folder of the analysis: name, description and descriptionformat.
     * @return int ID of the new folder.
     */
    public static function create_folder(array $folder): int {
        $record = new folder(0, (object) $folder);
        $record->create();
        return (int) $record->get('id');
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Clean a text of the file for a name or pattern: no HTML, no line breaks, at most 255 characters.
     *
     * The file may have been edited by hand. Names and patterns are saved as plain text with the length of
     * their database fields, so a text that does not fit would otherwise only fail when the job is saved.
     *
     * @param mixed $value Value of the file.
     * @return string Cleaned text, or an empty string if the value is no text.
     */
    private static function clean_text($value): string {
        if (!is_scalar($value)) {
            return '';
        }
        $text = trim(preg_replace('/\s+/u', ' ', clean_param((string) $value, PARAM_TEXT)));
        return \core_text::substr($text, 0, 255);
    }

    /**
     * Read the schedule of a job of the file.
     *
     * @param mixed $schedule Schedule of the file.
     * @param string $timezone Timezone of the dates and times.
     * @return stdClass|null Properties of the job ("fields") and fixed run times ("runtimes"),
     *     or null if the schedule cannot be read.
     */
    private static function parse_schedule($schedule, string $timezone): ?stdClass {
        $timezone = new DateTimeZone($timezone);
        $result = (object) ['fields' => ['scheduletype' => job::SCHEDULE_NONE], 'runtimes' => []];
        $type = is_array($schedule) ? ($schedule['type'] ?? 'none') : 'none';

        if ($type === 'none') {
            return $result;
        }
        if ($type === 'interval') {
            $days = (int) ($schedule['intervaldays'] ?? 0);
            $start = self::parse_time((string) ($schedule['startdate'] ?? ''), '!Y-m-d', $timezone);
            $end = empty($schedule['enddate']) ? null : self::parse_time((string) $schedule['enddate'], '!Y-m-d', $timezone);
            $validend = empty($schedule['enddate']) || $end !== null;
            $validtime = preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string) ($schedule['time'] ?? ''), $time);
            if ($days < 1 || $start === null || !$validend || !$validtime) {
                return null;
            }
            $result->fields = [
                'scheduletype' => job::SCHEDULE_INTERVAL,
                'intervaldays' => $days,
                'intervaltime' => (int) $time[1] * HOURSECS + (int) $time[2] * MINSECS,
                'startdate' => $start,
                'enddate' => $end,
            ];
            return $result;
        }
        if ($type === 'list') {
            foreach ($schedule['runtimes'] ?? [] as $runtime) {
                $time = self::parse_time((string) $runtime, '!Y-m-d H:i', $timezone);
                if ($time === null) {
                    return null;
                }
                $result->runtimes[] = $time;
            }
            $result->fields = ['scheduletype' => job::SCHEDULE_LIST];
            return $result;
        }
        return null;
    }

    /**
     * Read a date or a date and time of the file.
     *
     * @param string $value The text, e.g. '2026-03-23' or '2026-03-23 08:00'.
     * @param string $format Format for DateTimeImmutable::createFromFormat().
     * @param DateTimeZone $timezone Timezone of the text.
     * @return int|null Unix timestamp, or null if the text does not match the format.
     */
    private static function parse_time(string $value, string $format, DateTimeZone $timezone): ?int {
        $time = DateTimeImmutable::createFromFormat($format, $value, $timezone);
        if (!$time || $time->format(substr($format, 1)) !== $value) {
            return null;
        }
        return $time->getTimestamp();
    }

    /**
     * Find a target of the file on this site.
     *
     * @param array $target Target of the file, see {@see export}.
     * @param bool $samesite Whether the file was exported from this site.
     * @return int|null ID of the context, or null if it was not found.
     */
    private static function find_target(array $target, bool $samesite): ?int {
        global $DB;

        $idnumber = (string) ($target['idnumber'] ?? '');
        if (($target['type'] ?? '') === 'course') {
            $courseid = null;
            if ($idnumber !== '') {
                $courseid = $DB->get_field('course', 'id', ['idnumber' => $idnumber]) ?: null;
            }
            if (!$courseid && !empty($target['shortname'])) {
                $courseid = $DB->get_field('course', 'id', ['shortname' => $target['shortname']]) ?: null;
            }
            if (!$courseid && $samesite && !empty($target['id'])) {
                $courseid = $DB->get_field('course', 'id', ['id' => $target['id'], 'fullname' => $target['name'] ?? '']) ?: null;
            }
            return $courseid && (int) $courseid !== SITEID ? (int) \context_course::instance($courseid)->id : null;
        }

        $categoryid = null;
        if ($idnumber !== '') {
            $categoryid = $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber]) ?: null;
        }
        if (!$categoryid) {
            // By name, from the top level down along the path. Every level must be unique.
            $parentid = 0;
            foreach (array_merge($target['path'] ?? [], [$target]) as $level) {
                $ids = $DB->get_fieldset_select(
                    'course_categories',
                    'id',
                    'parent = ? AND name = ?',
                    [$parentid, (string) ($level['name'] ?? '')]
                );
                if (count($ids) !== 1) {
                    $parentid = 0;
                    break;
                }
                $parentid = (int) reset($ids);
            }
            $categoryid = $parentid ?: null;
        }
        if (!$categoryid && $samesite && !empty($target['id'])) {
            $conditions = ['id' => $target['id'], 'name' => $target['name'] ?? ''];
            $categoryid = $DB->get_field('course_categories', 'id', $conditions) ?: null;
        }
        return $categoryid ? (int) \context_coursecat::instance($categoryid)->id : null;
    }

    /**
     * Describe a target of the file for the preview: its path and name, with ID number.
     *
     * @param array $target Target of the file.
     * @return string Description of the target.
     */
    private static function target_label(array $target): string {
        $names = array_column(is_array($target['path'] ?? null) ? $target['path'] : [], 'name');
        $names[] = (string) ($target['name'] ?? '?');
        $label = implode(' / ', $names);
        if (!empty($target['idnumber'])) {
            $label .= ' (' . $target['idnumber'] . ')';
        }
        return $label;
    }

    /**
     * Find a role by its short name.
     *
     * @param string $shortname Short name of the role.
     * @return int|null ID of the role, or null if there is none.
     */
    private static function find_role(string $shortname): ?int {
        global $DB;

        if ($shortname === '') {
            return null;
        }
        $roleid = $DB->get_field('role', 'id', ['shortname' => $shortname]);
        return $roleid ? (int) $roleid : null;
    }
}
