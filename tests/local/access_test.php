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

/**
 * Unit tests for the access rules: site administrators change, users with the capability view.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
final class access_test extends \advanced_testcase {
    /**
     * Reset the database after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a user with the capability to view the jobs.
     *
     * @return \stdClass The user.
     */
    private function create_viewer(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability(access::CAPABILITY_VIEW, CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        return $user;
    }

    /**
     * Create a saved job.
     *
     * @return job The job.
     */
    private function create_job(): job {
        $this->setAdminUser();
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        return $job->create();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Checks.

    /**
     * Site administrators and users with the capability can view, other users cannot.
     */
    public function test_can_view(): void {
        $viewer = $this->create_viewer();
        $other = $this->getDataGenerator()->create_user();

        $this->assertTrue(access::can_view((int) get_admin()->id));
        $this->assertTrue(access::can_view((int) $viewer->id));
        $this->assertFalse(access::can_view((int) $other->id));

        $this->setUser($viewer);
        $this->assertTrue(access::can_view());
    }

    /**
     * Only site administrators can change something, also with the capability to view.
     */
    public function test_can_manage(): void {
        $this->setAdminUser();
        $this->assertTrue(access::can_manage());

        $this->setUser($this->create_viewer());
        $this->assertFalse(access::can_manage());
    }

    /**
     * Archived jobs are read-only for everyone, all jobs for users who are no site administrators.
     */
    public function test_is_readonly(): void {
        $job = $this->create_job();
        $archived = $this->create_job();
        $archived->archive();

        $this->assertFalse(access::is_readonly($job));
        $this->assertFalse(access::is_readonly(null));
        $this->assertTrue(access::is_readonly($archived));

        $this->setUser($this->create_viewer());
        $this->assertTrue(access::is_readonly($job));
        $this->assertTrue(access::is_readonly(null));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Requirements.

    /**
     * require_manage() lets site administrators pass and stops everyone else.
     */
    public function test_require_manage(): void {
        $this->setAdminUser();
        access::require_manage();

        $this->setUser($this->create_viewer());
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_nomanage', 'tool_capscheduler'));
        access::require_manage();
    }

    /**
     * require_change() stops changes of archived jobs, also for site administrators.
     */
    public function test_require_change(): void {
        $job = $this->create_job();
        access::require_change($job);

        $job->archive();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_jobarchived', 'tool_capscheduler'));
        access::require_change($job);
    }
}
