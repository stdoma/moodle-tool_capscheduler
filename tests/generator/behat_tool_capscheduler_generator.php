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
 * Behat data generator of the capability scheduler.
 *
 * Entities, e.g. Given the following "tool_capscheduler > jobs" exist:
 * - folders: name
 * - jobs: name, folder, targetlevel (category or course), scheduletype (none, interval or list),
 *   runtimes (e.g. ##tomorrow 10:00##)
 * - targets: job, and category (ID number) or course (short name)
 * - patterns: job, pattern, field (idnumber or shortname)
 * - rules: job, role (short name), capability, permission (allow, prevent, prohibit or inherit)
 * - job activations: job, to activate a job after its targets and rules exist
 * - holidays: day (YYYYMMDD), name, enabled
 *
 * Jobs and folders are found by their names.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_capscheduler_generator extends behat_generator_base {
    /**
     * Get the entities that Behat can create.
     *
     * @return array Entities, keyed by their name in the steps.
     */
    protected function get_creatable_entities(): array {
        return [
            'folders' => [
                'singular' => 'folder',
                'datagenerator' => 'folder',
                'required' => ['name'],
            ],
            'jobs' => [
                'singular' => 'job',
                'datagenerator' => 'job',
                'required' => ['name'],
                'switchids' => ['folder' => 'folderid'],
            ],
            'targets' => [
                'singular' => 'target',
                'datagenerator' => 'target',
                'required' => ['job'],
                'switchids' => ['job' => 'jobid', 'category' => 'categoryid', 'course' => 'courseid'],
            ],
            'patterns' => [
                'singular' => 'pattern',
                'datagenerator' => 'pattern',
                'required' => ['job', 'pattern'],
                'switchids' => ['job' => 'jobid'],
            ],
            'rules' => [
                'singular' => 'rule',
                'datagenerator' => 'rule',
                'required' => ['job', 'role', 'capability', 'permission'],
                'switchids' => ['job' => 'jobid', 'role' => 'roleid'],
            ],
            'job activations' => [
                'singular' => 'job activation',
                'datagenerator' => 'job_activation',
                'required' => ['job'],
                'switchids' => ['job' => 'jobid'],
            ],
            'holidays' => [
                'singular' => 'holiday',
                'datagenerator' => 'holiday',
                'required' => ['day'],
            ],
        ];
    }

    /**
     * Get the ID of a job from its name.
     *
     * @param string $name Name of the job.
     * @return int ID of the job.
     */
    protected function get_job_id(string $name): int {
        global $DB;

        return (int) $DB->get_field('tool_capscheduler_job', 'id', ['name' => $name], MUST_EXIST);
    }

    /**
     * Get the ID of a folder from its name.
     *
     * @param string $name Name of the folder.
     * @return int ID of the folder.
     */
    protected function get_folder_id(string $name): int {
        global $DB;

        return (int) $DB->get_field('tool_capscheduler_folder', 'id', ['name' => $name], MUST_EXIST);
    }
}
