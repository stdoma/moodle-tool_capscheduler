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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

/**
 * Behat steps of the capability scheduler: the pages of the plugin.
 *
 * Pages without a job, e.g. I am on the "tool_capscheduler > Jobs" page:
 * Jobs, Archive, Upcoming runs, Holidays, Folders.
 *
 * Pages of a job, found by its name, e.g. I am on the "My job" "tool_capscheduler > Precheck" page:
 * Edit, Targets, Rules, Precheck, Run, History.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat steps of the capability scheduler.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_capscheduler extends behat_base {
    /**
     * Get the URL of a page of the plugin without a job.
     *
     * @param string $page Name of the page: Jobs, Archive, Upcoming runs, Holidays or Folders.
     * @return moodle_url URL of the page.
     * @throws Exception If the page is unknown.
     */
    protected function resolve_page_url(string $page): moodle_url {
        $pages = [
            'jobs' => ['/admin/tool/capscheduler/index.php', []],
            'archive' => ['/admin/tool/capscheduler/index.php', ['archived' => 1]],
            'upcoming runs' => ['/admin/tool/capscheduler/upcoming.php', []],
            'holidays' => ['/admin/tool/capscheduler/holidays.php', []],
            'folders' => ['/admin/tool/capscheduler/folders.php', []],
        ];
        $key = core_text::strtolower($page);
        if (!isset($pages[$key])) {
            throw new Exception('Unrecognised tool_capscheduler page "' . $page . '".');
        }
        return new moodle_url($pages[$key][0], $pages[$key][1]);
    }

    /**
     * Get the URL of a page of a job.
     *
     * @param string $type Type of the page: Edit, Targets, Rules, Precheck, Run or History.
     * @param string $identifier Name of the job.
     * @return moodle_url URL of the page.
     * @throws Exception If the page is unknown.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;

        $jobid = (int) $DB->get_field('tool_capscheduler_job', 'id', ['name' => $identifier], MUST_EXIST);
        $pages = [
            'edit' => ['/admin/tool/capscheduler/edit.php', 'id'],
            'targets' => ['/admin/tool/capscheduler/targets.php', 'jobid'],
            'rules' => ['/admin/tool/capscheduler/rules.php', 'jobid'],
            'precheck' => ['/admin/tool/capscheduler/precheck.php', 'jobid'],
            'run' => ['/admin/tool/capscheduler/run.php', 'id'],
            'history' => ['/admin/tool/capscheduler/history.php', 'jobid'],
        ];
        $key = core_text::strtolower($type);
        if (!isset($pages[$key])) {
            throw new Exception('Unrecognised tool_capscheduler page type "' . $type . '".');
        }
        return new moodle_url($pages[$key][0], [$pages[$key][1] => $jobid]);
    }
}
