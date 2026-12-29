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
 * Unit tests for reverse jobs.
 *
 * First the methods of the class reverse, in their order, then how other
 * classes handle reverse jobs: job, precheck, executor and export.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(reverse::class)]
final class reverse_test extends \advanced_testcase {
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
     * Create a job that prohibits the capability in two course categories and asks for a reverse job.
     *
     * Before, the first category allows the capability, the second has no override.
     *
     * @return array The job and the contexts of the two categories.
     */
    private function create_original(): array {
        $job = new job(0, (object) ['name' => 'Original', 'targetlevel' => CONTEXT_COURSECAT, 'createreverse' => 1]);
        $job->create();
        $allowed = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        $inherited = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        assign_capability(self::CAPABILITY, CAP_ALLOW, $this->get_student_roleid(), $allowed->id);
        target::add_to_job($job->get('id'), [$allowed->id, $inherited->id]);
        rule::save_for_role($job->get('id'), $this->get_student_roleid(), [self::CAPABILITY => CAP_PROHIBIT]);
        return [new job($job->get('id')), $allowed, $inherited];
    }

    /**
     * Run the original job, which creates the reverse job.
     *
     * @return array The reverse job and the contexts of the two categories.
     */
    private function create_reverse(): array {
        [$original, $allowed, $inherited] = $this->create_original();
        executor::run($original, run::ORIGIN_MANUAL);
        $reverse = job::get_record(['reverseofjobid' => $original->get('id')]);
        return [$reverse, $allowed, $inherited, $original];
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Class reverse.

    /**
     * Entries can only belong to reverse jobs.
     */
    public function test_validate_jobid(): void {
        [$original, $allowed] = $this->create_original();

        $this->expectException(\core\invalid_persistent_exception::class);
        (new reverse(0, (object) [
            'jobid' => $original->get('id'),
            'contextid' => $allowed->id,
            'roleid' => $this->get_student_roleid(),
            'capability' => self::CAPABILITY,
            'permission' => CAP_ALLOW,
            'expected' => CAP_PROHIBIT,
        ]))->create();
    }

    /**
     * Removing an entry deactivates the reverse job.
     */
    public function test_after_delete(): void {
        [$reverse] = $this->create_reverse();
        $reverse->set('scheduletype', job::SCHEDULE_LIST);
        $reverse->update();
        $reverse->set_runtimes([time() + DAYSECS]);
        $reverse->activate();

        reverse::get_record(['jobid' => $reverse->get('id')], IGNORE_MULTIPLE)->delete();

        $this->assertFalse((bool) (new job($reverse->get('id')))->get('enabled'));
    }

    /**
     * The reverse job is only created if the option is set, and not by undo runs or reverse jobs.
     */
    public function test_create_if_requested(): void {
        global $DB;
        [$original] = $this->create_original();
        $run = run::start($original, run::ORIGIN_UNDO);
        $this->assertNull(reverse::create_if_requested($original, $run));

        $DB->set_field(job::TABLE, 'createreverse', 0, ['id' => $original->get('id')]);
        $run = run::start($original, run::ORIGIN_MANUAL);
        $this->assertNull(reverse::create_if_requested($original, $run));
    }

    /**
     * A run creates an inactive reverse job with the old permissions, switches the option off and notifies.
     */
    public function test_create_for_run(): void {
        [$reverse, $allowed, $inherited, $original] = $this->create_reverse();

        $this->assertNotFalse($reverse);
        $this->assertTrue($reverse->is_reverse());
        $this->assertFalse((bool) $reverse->get('enabled'));
        $this->assertEquals(job::SCHEDULE_NONE, $reverse->get('scheduletype'));
        $this->assertEquals(CONTEXT_COURSECAT, $reverse->get('targetlevel'));
        $this->assertFalse((bool) (new job($original->get('id')))->get('createreverse'));

        $entries = [];
        foreach (reverse::get_records(['jobid' => $reverse->get('id')]) as $entry) {
            $entries[(int) $entry->get('contextid')] = [(int) $entry->get('permission'), (int) $entry->get('expected')];
        }
        $this->assertSame([CAP_ALLOW, CAP_PROHIBIT], $entries[$allowed->id]);
        $this->assertSame([CAP_INHERIT, CAP_PROHIBIT], $entries[$inherited->id]);

        $queued = array_filter(
            \core\task\manager::get_adhoc_tasks('\tool_capscheduler\task\send_notification'),
            fn($task): bool => $task->get_custom_data()->name === 'reversecreated'
        );
        $this->assertCount(1, $queued);
    }

    /**
     * If the run changed nothing, no reverse job is created and the option stays set.
     */
    public function test_create_for_run_nothing_changed(): void {
        global $DB;
        [$original] = $this->create_original();
        executor::run($original, run::ORIGIN_MANUAL);
        // The option is set again, but the permissions are prohibited already.
        $DB->set_field(job::TABLE, 'createreverse', 1, ['id' => $original->get('id')]);

        executor::run(new job($original->get('id')), run::ORIGIN_MANUAL);

        $this->assertSame(1, job::count_records(['reverseofjobid' => $original->get('id')]));
        $this->assertTrue((bool) (new job($original->get('id')))->get('createreverse'));
    }

    /**
     * Only entries of the given reverse job are removed.
     */
    public function test_delete_from_job(): void {
        [$reverse] = $this->create_reverse();
        $entries = reverse::get_records(['jobid' => $reverse->get('id')]);
        $ids = array_map(fn(reverse $entry): int => (int) $entry->get('id'), $entries);

        $this->assertSame(0, reverse::delete_from_job($reverse->get('id') + 1, $ids));
        $this->assertSame(2, reverse::delete_from_job($reverse->get('id'), array_merge($ids, [999999])));
        $this->assertSame(0, reverse::count_records(['jobid' => $reverse->get('id')]));
    }

    /**
     * The notification links the original and the reverse job.
     */
    public function test_build_message(): void {
        $message = reverse::build_message((object) [
            'originalid' => 1,
            'originalname' => 'Original',
            'reverseid' => 2,
            'reversename' => 'Reverse: Original',
            'count' => 2,
        ]);

        $this->assertSame(get_string('message_reversecreated_subject', 'tool_capscheduler', 'Original'), $message->subject);
        $this->assertStringContainsString('edit.php?id=2', $message->html);
        $this->assertStringContainsString('reverse.php?jobid=2', $message->html);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Reverse jobs in other classes.

    /**
     * A reverse job can be activated with entries and a schedule, but not duplicated, and it has no targets.
     */
    public function test_job(): void {
        [$reverse] = $this->create_reverse();
        $this->assertTrue($reverse->has_targets_or_rules());
        $this->assertFalse($reverse->can_activate());

        $reverse->set('scheduletype', job::SCHEDULE_LIST);
        $reverse->update();
        $reverse->set_runtimes([time() + DAYSECS]);
        $this->assertTrue((new job($reverse->get('id')))->can_activate());

        $this->expectException(\moodle_exception::class);
        $reverse->duplicate();
    }

    /**
     * Deleting the original keeps the reverse job, marked as reverse job of a deleted job.
     */
    public function test_job_delete_original(): void {
        [$reverse, , , $original] = $this->create_reverse();
        $original = new job($original->get('id'));
        $original->archive();
        $original->delete();

        $reverse = new job($reverse->get('id'));
        $this->assertTrue($reverse->is_reverse());
        $this->assertEquals(0, $reverse->get('reverseofjobid'));
        $this->assertSame(2, reverse::count_records(['jobid' => $reverse->get('id')]));
    }

    /**
     * The precheck checks the entries and warns if a permission was changed since the original ran.
     */
    public function test_precheck(): void {
        [$reverse, $allowed] = $this->create_reverse();
        assign_capability(self::CAPABILITY, CAP_PREVENT, $this->get_student_roleid(), $allowed->id, true);

        $precheck = new precheck($reverse);

        $this->assertCount(2, $precheck->get_items());
        $this->assertFalse($precheck->has_errors());
        $this->assertSame(1, $precheck->get_counts()[precheck::STATUS_WARNING]);

        reverse::delete_from_job($reverse->get('id'), array_map(
            fn(reverse $entry): int => (int) $entry->get('id'),
            reverse::get_records(['jobid' => $reverse->get('id')])
        ));
        $this->assertTrue((new precheck(new job($reverse->get('id'))))->has_errors());
    }

    /**
     * Running the reverse job restores the old permissions, but skips permissions changed in the meantime.
     */
    public function test_executor(): void {
        [$reverse, $allowed, $inherited] = $this->create_reverse();
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($inherited));

        $run = executor::run($reverse, run::ORIGIN_MANUAL);
        $this->assertEquals(run::STATUS_SUCCESS, $run->get('status'));
        $this->assertEquals(CAP_ALLOW, $this->get_override($allowed));
        $this->assertFalse($this->get_override($inherited));

        // Changed by hand in the meantime: skipped.
        assign_capability(self::CAPABILITY, CAP_PREVENT, $this->get_student_roleid(), $allowed->id, true);
        executor::run(new job($reverse->get('id')), run::ORIGIN_MANUAL);
        $this->assertEquals(CAP_PREVENT, $this->get_override($allowed));
    }

    /**
     * Reverse jobs are not exported, neither alone nor in a bulk action.
     */
    public function test_export(): void {
        [$reverse, , , $original] = $this->create_reverse();

        $jobs = export::build([$original->get('id'), $reverse->get('id')])['jobs'];

        $this->assertCount(1, $jobs);
        $this->assertNotNull(bulk::check('export', $reverse));
    }
}
