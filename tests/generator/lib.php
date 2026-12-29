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
 * Data generator of the capability scheduler, for unit tests and Behat.
 *
 * Creates folders, jobs, targets, patterns, rules and holidays with sensible
 * defaults. Values can be given as in the database or, for Behat, as words:
 * the target level as "category" or "course", the schedule type as "none",
 * "interval" or "list", the permission as "allow", "prevent", "prohibit" or
 * "inherit", and the run times as a comma separated list.
 *
 * Adding targets or rules deactivates a job, like on the pages. To get an
 * active job, call {@see self::create_job_activation()} after its targets and
 * rules have been created.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\local\folder;
use tool_capscheduler\local\holiday;
use tool_capscheduler\local\job;
use tool_capscheduler\local\pattern;
use tool_capscheduler\local\rule;
use tool_capscheduler\local\target;

/**
 * Data generator of the capability scheduler.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_capscheduler_generator extends component_generator_base {
    /** @var int Number of jobs created, for default names. */
    protected $jobcount = 0;

    /** @var int Number of folders created, for default names. */
    protected $foldercount = 0;

    /**
     * Reset the counters between tests.
     */
    public function reset() {
        $this->jobcount = 0;
        $this->foldercount = 0;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Folders and jobs.

    /**
     * Create a folder.
     *
     * @param array|stdClass $record Fields of the folder: name (default "Folder n"), description, parentid.
     * @return folder The folder.
     */
    public function create_folder($record = []): folder {
        $this->foldercount++;
        $record = (array) $record;
        $record['name'] = $record['name'] ?? 'Folder ' . $this->foldercount;
        return (new folder(0, (object) $record))->create();
    }

    /**
     * Create a job; it is inactive, like every new job.
     *
     * @param array|stdClass $record Fields of the job: name (default "Job n"), description, folderid,
     *     targetlevel (default course category), scheduletype (default none), intervaldays, intervaltime,
     *     startdate, enddate, and runtimes (fixed run times, as array or comma separated list).
     * @return job The job.
     */
    public function create_job($record = []): job {
        $this->jobcount++;
        $record = (array) $record;
        $runtimes = $record['runtimes'] ?? [];
        unset($record['runtimes']);

        $record['name'] = $record['name'] ?? 'Job ' . $this->jobcount;
        $record['targetlevel'] = $this->get_targetlevel($record['targetlevel'] ?? CONTEXT_COURSECAT);
        $record['scheduletype'] = $this->get_scheduletype($record['scheduletype'] ?? ($runtimes ? 'list' : 'none'));
        $job = (new job(0, (object) $record))->create();

        if (!is_array($runtimes)) {
            $runtimes = explode(',', (string) $runtimes);
        }
        if ($runtimes) {
            $job->set_runtimes(array_map('intval', $runtimes));
        }
        return new job($job->get('id'));
    }

    /**
     * Activate a job directly, without checking it; used after its targets and rules have been created.
     *
     * @param array|stdClass $record Fields: jobid.
     * @return job The active job.
     */
    public function create_job_activation($record): job {
        global $DB;

        $record = (array) $record;
        $DB->set_field(job::TABLE, 'enabled', 1, ['id' => $record['jobid']]);
        return new job($record['jobid']);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Content of jobs.

    /**
     * Add a target to a job.
     *
     * @param array|stdClass $record Fields: jobid, and contextid, categoryid or courseid.
     * @return target The target.
     */
    public function create_target($record): target {
        $record = (array) $record;
        if (!empty($record['categoryid'])) {
            $contextid = context_coursecat::instance($record['categoryid'])->id;
        } else if (!empty($record['courseid'])) {
            $contextid = context_course::instance($record['courseid'])->id;
        } else {
            $contextid = (int) $record['contextid'];
        }
        target::add_to_job((int) $record['jobid'], [$contextid]);
        return target::get_record(['jobid' => $record['jobid'], 'contextid' => $contextid]);
    }

    /**
     * Add a pattern to a job.
     *
     * @param array|stdClass $record Fields: jobid, pattern, field (default ID number).
     * @return pattern The pattern.
     */
    public function create_pattern($record): pattern {
        $record = (array) $record;
        $record['field'] = $record['field'] ?? pattern::FIELD_IDNUMBER;
        return (new pattern(0, (object) $record))->create();
    }

    /**
     * Add a rule to a job.
     *
     * @param array|stdClass $record Fields: jobid, roleid, capability, permission (number or word).
     * @return rule The rule.
     */
    public function create_rule($record): rule {
        $record = (array) $record;
        $record['permission'] = $this->get_permission($record['permission']);
        return (new rule(0, (object) $record))->create();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Holidays.

    /**
     * Create a holiday.
     *
     * @param array|stdClass $record Fields: day (YYYYMMDD), name, enabled (default 1).
     * @return holiday The holiday.
     */
    public function create_holiday($record): holiday {
        $record = (array) $record;
        $record['day'] = (int) $record['day'];
        return (new holiday(0, (object) $record))->create();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Get the target level from a number or a word.
     *
     * @param int|string $value CONTEXT_COURSECAT, CONTEXT_COURSE, "category" or "course".
     * @return int The target level.
     */
    protected function get_targetlevel($value): int {
        $words = ['category' => CONTEXT_COURSECAT, 'course' => CONTEXT_COURSE];
        return $words[$value] ?? (int) $value;
    }

    /**
     * Get the schedule type from a number or a word.
     *
     * @param int|string $value One of the job::SCHEDULE_* constants, "none", "interval" or "list".
     * @return int The schedule type.
     */
    protected function get_scheduletype($value): int {
        $words = ['none' => job::SCHEDULE_NONE, 'interval' => job::SCHEDULE_INTERVAL, 'list' => job::SCHEDULE_LIST];
        return $words[$value] ?? (int) $value;
    }

    /**
     * Get the permission from a number or a word.
     *
     * @param int|string $value CAP_* constant, "inherit", "allow", "prevent" or "prohibit".
     * @return int The permission.
     */
    protected function get_permission($value): int {
        $words = ['inherit' => CAP_INHERIT, 'allow' => CAP_ALLOW, 'prevent' => CAP_PREVENT, 'prohibit' => CAP_PROHIBIT];
        return $words[$value] ?? (int) $value;
    }
}
