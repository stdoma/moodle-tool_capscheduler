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
 * Unit tests for the execution of jobs.
 *
 * The tests follow the order of the methods in the class executor. The
 * private methods are tested through run().
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(executor::class)]
final class executor_test extends \advanced_testcase {
    /** @var string Capability changed by the rules of the tests. */
    private const CAPABILITY = 'enrol/self:unenrolself';

    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Get the ID of the role student.
     *
     * @return int ID of the role.
     */
    private function get_student_roleid(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    }

    /**
     * Create a job with a course category as target and a rule for the role student.
     *
     * @param int $permission Permission of the rule.
     * @return array The job and the context of the category.
     */
    private function create_job(int $permission = CAP_PROHIBIT): array {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        target::add_to_job($job->get('id'), [$context->id]);
        rule::save_for_role($job->get('id'), $this->get_student_roleid(), [self::CAPABILITY => $permission]);
        return [new job($job->get('id')), $context];
    }

    /**
     * Get the override of the role student for the capability in a context.
     *
     * @param \context $context The context.
     * @return int|false The permission, or false if there is no override.
     */
    private function get_override(\context $context) {
        global $DB;
        return $DB->get_field('role_capabilities', 'permission', [
            'contextid' => $context->id,
            'roleid' => $this->get_student_roleid(),
            'capability' => self::CAPABILITY,
        ]);
    }

    /**
     * run() sets the permission, logs the change and remembers the last run.
     */
    public function test_run(): void {
        [$job, $context] = $this->create_job();

        $run = executor::run($job, run::ORIGIN_MANUAL);

        $this->assertEquals(run::STATUS_SUCCESS, $run->get('status'));
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($context));
        $changes = array_values(change::get_for_run($run->get('id')));
        $this->assertCount(1, $changes);
        $this->assertEquals(change::RESULT_CHANGED, $changes[0]->result);
        $this->assertEquals(CAP_INHERIT, $changes[0]->oldpermission);
        $this->assertEquals(CAP_PROHIBIT, $changes[0]->newpermission);
        $this->assertEquals($run->get('timestarted'), (new job($job->get('id')))->get('lastrun'));
    }

    /**
     * A second run leaves the permission as it is and logs it as unchanged.
     */
    public function test_run_unchanged(): void {
        [$job] = $this->create_job();
        executor::run($job, run::ORIGIN_MANUAL);

        $run = executor::run($job, run::ORIGIN_MANUAL);

        $this->assertEquals(run::STATUS_SUCCESS, $run->get('status'));
        $this->assertSame(1, (new run($run->get('id')))->get_counts()[change::RESULT_UNCHANGED]);
    }

    /**
     * A rule with "inherit" removes an existing override and logs its old value.
     */
    public function test_run_inherit(): void {
        [$job, $context] = $this->create_job(CAP_INHERIT);
        assign_capability(self::CAPABILITY, CAP_ALLOW, $this->get_student_roleid(), $context->id, true);

        $run = executor::run($job, run::ORIGIN_MANUAL);

        $this->assertFalse($this->get_override($context));
        $changes = array_values(change::get_for_run($run->get('id')));
        $this->assertEquals(CAP_ALLOW, $changes[0]->oldpermission);
    }

    /**
     * A target that was deleted in Moodle is skipped and logged; the other targets are changed.
     */
    public function test_run_target_missing(): void {
        [$job, $context] = $this->create_job();
        $other = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        target::add_to_job($job->get('id'), [$other->id]);
        \core_course_category::get($other->instanceid)->delete_full(false);

        $run = executor::run(new job($job->get('id')), run::ORIGIN_MANUAL);

        $this->assertEquals(run::STATUS_SUCCESS, $run->get('status'));
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($context));
        $counts = (new run($run->get('id')))->get_counts();
        $this->assertSame(1, $counts[change::RESULT_CHANGED]);
        $this->assertSame(1, $counts[change::RESULT_SKIPPED]);
    }

    /**
     * Errors in the precheck abort the run before anything is changed.
     */
    public function test_run_aborted(): void {
        $job = new job(0, (object) ['name' => 'Empty job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();

        $run = executor::run($job, run::ORIGIN_MANUAL);

        $this->assertEquals(run::STATUS_ABORTED, $run->get('status'));
        $this->assertSame(get_string('run_message_aborted', 'tool_capscheduler', 2), $run->get('message'));
        $this->assertSame([], change::get_for_run($run->get('id')));
        $this->assertNull((new job($job->get('id')))->get('lastrun'));
    }

    /**
     * Archived jobs cannot run.
     */
    public function test_run_archived(): void {
        [$job] = $this->create_job();
        $job->archive();

        $this->expectException(\moodle_exception::class);
        executor::run($job, run::ORIGIN_MANUAL);
    }

    /**
     * set_permission() sets the override exactly, and removes it for "inherit".
     */
    public function test_set_permission(): void {
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);

        executor::set_permission(self::CAPABILITY, CAP_ALLOW, $this->get_student_roleid(), $context->id);
        $this->assertEquals(CAP_ALLOW, $this->get_override($context));

        executor::set_permission(self::CAPABILITY, CAP_INHERIT, $this->get_student_roleid(), $context->id);
        $this->assertFalse($this->get_override($context));
    }
}
