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
use tool_capscheduler\local\rule;
use tool_capscheduler\local\target;

/**
 * Unit tests for the web service with the summary of the precheck.
 *
 * The precheck itself is tested in precheck_test; these tests check the
 * numbers, the permission and the format of the return value.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(precheck_summary::class)]
final class precheck_summary_test extends \advanced_testcase {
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
     * A complete job without problems has one ok result and no errors.
     */
    public function test_execute(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $job = $this->create_job();
        $category = $this->getDataGenerator()->create_category();
        target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);

        $result = precheck_summary::execute($job->get('id'));
        $result = external_api::clean_returnvalue(precheck_summary::execute_returns(), $result);

        $this->assertSame(0, $result['errors']);
        $this->assertSame(0, $result['warnings']);
        $this->assertSame(0, $result['unchanged']);
        $this->assertSame(1, $result['ok']);
        $this->assertSame([], $result['joberrors']);
    }

    /**
     * A job without targets and rules reports the errors of the job as a whole.
     */
    public function test_execute_empty_job(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $job = $this->create_job();

        $result = precheck_summary::execute($job->get('id'));
        $result = external_api::clean_returnvalue(precheck_summary::execute_returns(), $result);

        $this->assertCount(2, $result['joberrors']);
    }

    /**
     * Users without the capability of the plugin get an error.
     */
    public function test_execute_requires_capability(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\required_capability_exception::class);
        precheck_summary::execute($job->get('id'));
    }
}
