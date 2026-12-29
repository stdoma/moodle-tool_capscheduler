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

namespace tool_capscheduler\external;

use core_external\external_api;
use tool_capscheduler\local\job;

/**
 * Unit tests for the web service to search targets.
 *
 * The search itself is tested in target_test; these tests check the
 * permission and the format of the return value.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(search_targets::class)]
final class search_targets_test extends \advanced_testcase {
    /**
     * Create a job for course categories.
     *
     * @return job The job.
     */
    private function create_job(): job {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        return $job->create();
    }

    /**
     * Administrators get the results in the format of the web service.
     */
    public function test_execute(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['idnumber' => 'SMSB-SoSe26-WPM']);
        $job = $this->create_job();

        $result = search_targets::execute($job->get('id'), 'WPM');
        $result = external_api::clean_returnvalue(search_targets::execute_returns(), $result);

        $this->assertCount(1, $result['targets']);
        $this->assertSame(\context_coursecat::instance($category->id)->id, $result['targets'][0]['contextid']);
        $this->assertSame('SMSB-SoSe26-WPM', $result['targets'][0]['idnumberpath']);
        $this->assertFalse($result['overflow']);
    }

    /**
     * Users without the capability of the plugin get an error.
     */
    public function test_execute_requires_capability(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\required_capability_exception::class);
        search_targets::execute($job->get('id'), 'WPM');
    }

    /**
     * Users who can only view the jobs cannot search targets either: only site administrators add targets.
     */
    public function test_execute_viewer(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('tool/capscheduler:view', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);

        $this->expectException(\moodle_exception::class);
        search_targets::execute($job->get('id'), 'WPM');
    }
}
