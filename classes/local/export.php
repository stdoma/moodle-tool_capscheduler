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
use tool_capscheduler\event;

/**
 * Export of jobs to a JSON file, for the import on this or another site.
 *
 * The file describes every job without database IDs of the site, so it can
 * be imported elsewhere:
 * - targets by name, ID number and the path of their parent categories
 *   (course categories) or by short name and ID number (courses); the ID of
 *   the site is added only as a hint for an import on the same site,
 * - rules by the short name of the role and the name of the capability,
 * - dates and times as text in the timezone of the site, which is named in
 *   the file.
 *
 * Not exported are the state of the job (active, archived), runtime fields
 * like the next run, and targets whose category or course no longer exists.
 * The format has a version number, so a later import can still read older
 * files.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export {
    /** @var string Name of the format, checked by the import. */
    public const FORMAT = 'tool_capscheduler';

    /** @var int Version of the format. */
    public const VERSION = 1;

    /** @var string[] Names of the schedule types in the file. */
    private const SCHEDULE_TYPES = [
        job::SCHEDULE_NONE => 'none',
        job::SCHEDULE_INTERVAL => 'interval',
        job::SCHEDULE_LIST => 'list',
    ];

    /** @var string[] Names of the pre-warning modes in the file. */
    private const WARN_MODES = [
        job::WARN_GLOBAL => 'global',
        job::WARN_ON => 'on',
        job::WARN_OFF => 'off',
    ];

    /** @var string[] Names of the permissions in the file. */
    private const PERMISSIONS = [
        CAP_INHERIT => 'inherit',
        CAP_ALLOW => 'allow',
        CAP_PREVENT => 'prevent',
        CAP_PROHIBIT => 'prohibit',
    ];

    // ----------------------------------------------------------------------------------------------------------------
    // File.

    /**
     * Build the content of the export file.
     *
     * @param int[] $jobids IDs of the jobs; jobs that no longer exist and reverse jobs are left out.
     * @return array Content of the file: format, version, time and timezone of the export, site and jobs.
     */
    public static function build(array $jobids): array {
        global $CFG;

        $jobs = [];
        foreach (array_unique(array_map('intval', $jobids)) as $jobid) {
            $job = job::get_record(['id' => $jobid]);
            // Reverse jobs are not exported: their entries belong to the courses of this site.
            if ($job && !$job->is_reverse()) {
                $jobs[] = self::job_data($job);
            }
        }
        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported' => self::format_time(time(), 'Y-m-d H:i'),
            'timezone' => \core_date::get_server_timezone(),
            'site' => $CFG->wwwroot,
            'release' => $CFG->release,
            'jobs' => $jobs,
        ];
    }

    /**
     * Get the content of the export file as JSON, readable for people as well.
     *
     * @param int[] $jobids IDs of the jobs.
     * @return string JSON of {@see self::build()}.
     */
    public static function to_json(array $jobids): string {
        return json_encode(self::build($jobids), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Get the name of the export file.
     *
     * One job: capscheduler-<name of the job>-<date>-<time>.json, several
     * jobs: capscheduler-jobs-<date>-<time>.json.
     *
     * @param int[] $jobids IDs of the jobs.
     * @return string Name of the file.
     */
    public static function filename(array $jobids): string {
        $time = self::format_time(time(), 'Ymd-Hi');
        $jobids = array_unique(array_map('intval', $jobids));
        if (count($jobids) === 1 && ($job = job::get_record(['id' => reset($jobids)]))) {
            $name = \core_text::strtolower(\core_text::specialtoascii($job->get('name')));
            $name = trim(preg_replace('/[^a-z0-9]+/', '-', $name), '-');
            return 'capscheduler-' . ($name !== '' ? $name : 'job') . '-' . $time . '.json';
        }
        return 'capscheduler-jobs-' . $time . '.json';
    }

    /**
     * Send the export file to the browser as download and stop the script.
     *
     * Every exported job is logged with an event of its own.
     *
     * @param int[] $jobids IDs of the jobs.
     */
    public static function send(array $jobids): void {
        foreach (array_unique(array_map('intval', $jobids)) as $jobid) {
            if (job::record_exists($jobid)) {
                event\job_exported::create_for_job($jobid)->trigger();
            }
        }
        send_file(self::to_json($jobids), self::filename($jobids), 0, 0, true, true, 'application/json');
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Content of a job.

    /**
     * Describe a job for the export file.
     *
     * @param job $job The job.
     * @return array Settings, folder, schedule, targets, patterns and rules of the job.
     */
    public static function job_data(job $job): array {
        global $DB;

        $folder = null;
        if ($job->get('folderid') && ($record = folder::get_record(['id' => $job->get('folderid')]))) {
            $folder = [
                'name' => $record->get('name'),
                'description' => (string) $record->get('description'),
                'descriptionformat' => (int) $record->get('descriptionformat'),
            ];
        }
        $reverseof = null;
        if ($job->get('reverseofjobid')) {
            $reverseof = $DB->get_field(job::TABLE, 'name', ['id' => $job->get('reverseofjobid')]) ?: null;
        }

        $targets = [];
        foreach (target::get_records(['jobid' => $job->get('id')], 'id') as $target) {
            $data = self::target_data($target);
            if ($data !== null) {
                $targets[] = $data;
            }
        }
        // Patterns are exported as they are: they are resolved on the site the job is imported to.
        $patterns = [];
        foreach (pattern::get_records(['jobid' => $job->get('id')], 'id') as $pattern) {
            $patterns[] = ['field' => $pattern->get('field'), 'pattern' => $pattern->get('pattern')];
        }
        $rules = [];
        foreach (rule::get_records(['jobid' => $job->get('id')], 'id') as $rule) {
            $rules[] = self::rule_data($rule);
        }

        return [
            'name' => $job->get('name'),
            'description' => (string) $job->get('description'),
            'descriptionformat' => (int) $job->get('descriptionformat'),
            'folder' => $folder,
            'targetlevel' => (int) $job->get('targetlevel') === CONTEXT_COURSE ? 'course' : 'coursecat',
            'schedule' => self::schedule_data($job),
            'maxdelay' => $job->get('maxdelay') === null ? null : (int) $job->get('maxdelay'),
            'warnmode' => self::WARN_MODES[(int) $job->get('warnmode')],
            'createreverse' => (bool) $job->get('createreverse'),
            'reverseof' => $reverseof,
            'targets' => $targets,
            'patterns' => $patterns,
            'rules' => $rules,
        ];
    }

    /**
     * Describe the schedule of a job.
     *
     * @param job $job The job.
     * @return array Type of the schedule and, depending on it, interval or run times.
     */
    private static function schedule_data(job $job): array {
        $type = (int) $job->get('scheduletype');
        $data = ['type' => self::SCHEDULE_TYPES[$type]];

        if ($type === job::SCHEDULE_INTERVAL) {
            $time = (int) $job->get('intervaltime');
            $data += [
                'intervaldays' => (int) $job->get('intervaldays'),
                'time' => sprintf('%02d:%02d', intdiv($time, HOURSECS), intdiv($time % HOURSECS, MINSECS)),
                'startdate' => self::format_time((int) $job->get('startdate'), 'Y-m-d'),
                'enddate' => $job->get('enddate') ? self::format_time((int) $job->get('enddate'), 'Y-m-d') : null,
            ];
        } else if ($type === job::SCHEDULE_LIST) {
            $data['runtimes'] = array_map(
                fn(int $runtime): string => self::format_time($runtime, 'Y-m-d H:i'),
                $job->get_runtimes()
            );
        }
        return $data;
    }

    /**
     * Describe a target, so it can be found again on another site.
     *
     * @param target $target The target.
     * @return array|null Course category or course, or null if it no longer exists.
     */
    private static function target_data(target $target): ?array {
        global $DB;

        $context = $target->get_context();
        if (!$context) {
            return null;
        }

        if ((int) $context->contextlevel === CONTEXT_COURSE) {
            $course = $DB->get_record('course', ['id' => $context->instanceid], 'id, fullname, shortname, idnumber', MUST_EXIST);
            return [
                'type' => 'course',
                'id' => (int) $course->id,
                'name' => $course->fullname,
                'shortname' => $course->shortname,
                'idnumber' => $course->idnumber,
            ];
        }

        // The path of a category lists the IDs of its parents and of itself, e.g. /3/12/15.
        $category = $DB->get_record('course_categories', ['id' => $context->instanceid], 'id, name, idnumber, path', MUST_EXIST);
        $parentids = array_values(array_filter(explode('/', $category->path)));
        array_pop($parentids);
        $parents = $parentids ? $DB->get_records_list('course_categories', 'id', $parentids, '', 'id, name, idnumber') : [];
        $path = [];
        foreach ($parentids as $parentid) {
            $path[] = ['name' => $parents[$parentid]->name, 'idnumber' => $parents[$parentid]->idnumber];
        }
        return [
            'type' => 'coursecat',
            'id' => (int) $category->id,
            'name' => $category->name,
            'idnumber' => $category->idnumber,
            'path' => $path,
        ];
    }

    /**
     * Describe a rule by the short name of the role, the capability and the permission.
     *
     * @param rule $rule The rule.
     * @return array Role, capability and permission.
     */
    private static function rule_data(rule $rule): array {
        global $DB;

        return [
            'role' => $DB->get_field('role', 'shortname', ['id' => $rule->get('roleid')]) ?: null,
            'capability' => $rule->get('capability'),
            'permission' => self::PERMISSIONS[(int) $rule->get('permission')],
        ];
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Format a time in the timezone of the site.
     *
     * @param int $time Unix timestamp.
     * @param string $format Format for DateTimeImmutable::format(), e.g. 'Y-m-d'.
     * @return string The formatted time.
     */
    private static function format_time(int $time, string $format): string {
        return (new DateTimeImmutable('@' . $time))->setTimezone(\core_date::get_server_timezone_object())->format($format);
    }
}
