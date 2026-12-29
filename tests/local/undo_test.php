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
 * Unit tests for undoing runs.
 *
 * The tests follow the order of the methods in the class undo. The private
 * method apply() is tested through execute().
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(undo::class)]
final class undo_test extends \advanced_testcase {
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
     * Create a job with two course categories as targets and a rule for the role student, and run it.
     *
     * The first category has no override before the run, the second one "allow".
     *
     * @return array The job, the run and the contexts of the two categories.
     */
    private function create_run(): array {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        $first = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        $second = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        assign_capability(self::CAPABILITY, CAP_ALLOW, $this->get_student_roleid(), $second->id, true);
        target::add_to_job($job->get('id'), [$first->id, $second->id]);
        rule::save_for_role($job->get('id'), $this->get_student_roleid(), [self::CAPABILITY => CAP_PROHIBIT]);
        $job = new job($job->get('id'));
        return [$job, executor::run($job, run::ORIGIN_MANUAL), $first, $second];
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
     * check() allows a successful run with changes and names the reason for all other runs.
     */
    public function test_check(): void {
        [$job, $run] = $this->create_run();
        $this->assertNull(undo::check($run));

        // A run without changes: the second run finds everything set already.
        $second = executor::run($job, run::ORIGIN_MANUAL);
        $this->assertSame(get_string('undo_blocked_nochanges', 'tool_capscheduler'), undo::check($second));

        // Undone already, and the undo itself.
        $undorun = undo::execute($run);
        $this->assertSame(get_string('undo_blocked_done', 'tool_capscheduler'), undo::check($run));
        $this->assertSame(get_string('undo_blocked_undo', 'tool_capscheduler'), undo::check($undorun));

        // Not successful, and details deleted.
        $failed = run::start($job, run::ORIGIN_MANUAL);
        $failed->finish(run::STATUS_FAILED, 'Error');
        $this->assertSame(get_string('undo_blocked_status', 'tool_capscheduler'), undo::check($failed));
        $second->set('detailspurged', true);
        $this->assertSame(get_string('undo_blocked_purged', 'tool_capscheduler'), undo::check($second));

        // Archived job.
        $job->archive();
        $this->assertSame(get_string('undo_blocked_archived', 'tool_capscheduler'), undo::check($failed));
    }

    /**
     * get_undo_run() finds the successful undo of a run.
     */
    public function test_get_undo_run(): void {
        [, $run] = $this->create_run();
        $this->assertNull(undo::get_undo_run($run));

        $undorun = undo::execute($run);
        $this->assertEquals($undorun->get('id'), undo::get_undo_run($run)->get('id'));
    }

    /**
     * get_items() marks permissions changed since the run as conflict and deleted targets as missing.
     */
    public function test_get_items(): void {
        [, $run, $first, $second] = $this->create_run();
        $items = undo::get_items($run);
        $this->assertCount(2, $items);
        $this->assertSame([undo::ITEM_OK, undo::ITEM_OK], array_column($items, 'status'));

        // Changed by hand after the run.
        assign_capability(self::CAPABILITY, CAP_ALLOW, $this->get_student_roleid(), $first->id, true);
        // Deleted in Moodle.
        $this->redirectMessages();
        \core_course_category::get($second->instanceid)->delete_full(false);

        $items = undo::get_items($run);
        $this->assertSame([undo::ITEM_CONFLICT, undo::ITEM_MISSING], array_column($items, 'status'));
    }

    /**
     * execute() sets the old values back: no override where there was none, the old override otherwise.
     */
    public function test_execute(): void {
        [, $run, $first, $second] = $this->create_run();
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($first));

        $undorun = undo::execute($run);

        $this->assertEquals(run::STATUS_SUCCESS, $undorun->get('status'));
        $this->assertEquals(run::ORIGIN_UNDO, $undorun->get('origin'));
        $this->assertEquals($run->get('id'), $undorun->get('revertofrunid'));
        $this->assertFalse($this->get_override($first));
        $this->assertEquals(CAP_ALLOW, $this->get_override($second));
        $this->assertSame(2, (new run($undorun->get('id')))->get_counts()[change::RESULT_CHANGED]);
    }

    /**
     * execute() skips permissions changed since the run, so the later change stays.
     */
    public function test_execute_conflict(): void {
        [, $run, $first, $second] = $this->create_run();
        assign_capability(self::CAPABILITY, CAP_ALLOW, $this->get_student_roleid(), $first->id, true);

        $undorun = undo::execute($run);

        $this->assertEquals(CAP_ALLOW, $this->get_override($first));
        $this->assertEquals(CAP_ALLOW, $this->get_override($second));
        $counts = (new run($undorun->get('id')))->get_counts();
        $this->assertSame(1, $counts[change::RESULT_CHANGED]);
        $this->assertSame(1, $counts[change::RESULT_SKIPPED]);
    }

    /**
     * execute() refuses runs that cannot be undone.
     */
    public function test_execute_blocked(): void {
        [, $run] = $this->create_run();
        undo::execute($run);

        $this->expectException(\moodle_exception::class);
        undo::execute($run);
    }
}
