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
 * Unit tests for the clean-up: targets deleted in Moodle and old change details.
 *
 * The course categories are deleted the normal way, so the observer of the
 * plugin calls cleanup::target_deleted() like in a running site. The change
 * details are deleted directly and by the nightly scheduled task.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cleanup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\task\daily_cleanup::class)]
final class cleanup_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create an active job with course categories as targets.
     *
     * @param string $name Name of the job.
     * @param \context_coursecat[] $contexts Targets of the job.
     * @return job The active job.
     */
    private function create_job(string $name, array $contexts): job {
        global $DB;

        $job = new job(0, (object) ['name' => $name, 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        target::add_to_job($job->get('id'), array_map(fn(\context_coursecat $context): int => $context->id, $contexts));
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        $job->set_runtimes([time() + DAYSECS]);
        $job->activate();
        return $job;
    }

    /**
     * Create a course category and get its context.
     *
     * @param string $name Name of the category.
     * @return \context_coursecat Context of the category.
     */
    private function create_category(string $name): \context_coursecat {
        return \context_coursecat::instance($this->getDataGenerator()->create_category(['name' => $name])->id);
    }

    /**
     * Create a finished run with one logged change.
     *
     * @param job $job The job of the run.
     * @param int $timefinished When the run ended.
     * @param int $status Status of the run.
     * @return run The run.
     */
    private function create_run(job $job, int $timefinished, int $status = run::STATUS_SUCCESS): run {
        global $DB;

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->set_counts(change::add($run->get('id'), [(object) [
            'contextid' => \context_system::instance()->id,
            'roleid' => 5,
            'capability' => 'enrol/self:unenrolself',
            'oldpermission' => CAP_INHERIT,
            'newpermission' => CAP_PROHIBIT,
            'result' => change::RESULT_CHANGED,
        ]]));
        if ($status !== run::STATUS_RUNNING) {
            $run->finish($status);
            $DB->set_field(run::TABLE, 'timefinished', $timefinished, ['id' => $run->get('id')]);
        }
        return new run($run->get('id'));
    }

    /**
     * Delete a course category the normal way, which triggers the observer.
     *
     * @param \context_coursecat $context Context of the category.
     */
    private function delete_category(\context_coursecat $context): void {
        \core_course_category::get($context->instanceid)->delete_full(false);
    }

    /**
     * By default the target stays in the job, the job stays active and the recipients are notified.
     */
    public function test_target_deleted_kept(): void {
        $deleted = $this->create_category('Old term');
        $job = $this->create_job('Job', [$deleted]);
        $sink = $this->redirectMessages();

        $this->delete_category($deleted);
        $this->runAdhocTasks('\tool_capscheduler\task\send_notification');

        $this->assertSame(1, target::count_records(['jobid' => $job->get('id')]));
        $this->assertTrue((bool) (new job($job->get('id')))->get('enabled'));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame(get_string('message_targetdeleted_subject', 'tool_capscheduler', 'Old term'), $messages[0]->subject);
    }

    /**
     * With the setting, the target is removed; a job without any target left is deactivated.
     */
    public function test_target_deleted_cleaned(): void {
        set_config('autocleanup', 1, 'tool_capscheduler');
        $deleted = $this->create_category('Old term');
        $withother = $this->create_job('Job with another target', [$deleted, $this->create_category('Other')]);
        $onlydeleted = $this->create_job('Job with this target only', [$deleted]);
        $sink = $this->redirectMessages();

        $this->delete_category($deleted);
        $this->runAdhocTasks('\tool_capscheduler\task\send_notification');

        $this->assertSame(1, target::count_records(['jobid' => $withother->get('id')]));
        $this->assertTrue((bool) (new job($withother->get('id')))->get('enabled'));
        $this->assertSame(0, target::count_records(['jobid' => $onlydeleted->get('id')]));
        $this->assertFalse((bool) (new job($onlydeleted->get('id')))->get('enabled'));

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString(
            get_string('message_targetdeleted_deactivated', 'tool_capscheduler'),
            $messages[0]->fullmessagehtml
        );
    }

    /**
     * Archived jobs keep their targets, and nobody is notified about them.
     */
    public function test_target_deleted_archived(): void {
        set_config('autocleanup', 1, 'tool_capscheduler');
        $deleted = $this->create_category('Old term');
        $job = $this->create_job('Job', [$deleted]);
        $job->archive();
        $sink = $this->redirectMessages();

        $this->delete_category($deleted);
        $this->runAdhocTasks('\tool_capscheduler\task\send_notification');

        $this->assertSame(1, target::count_records(['jobid' => $job->get('id')]));
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * Every recipient is only told about the jobs he or she is a recipient of.
     */
    public function test_target_deleted_job_recipients(): void {
        $deleted = $this->create_category('Old term');
        $globaljob = $this->create_job('Job of the global recipients', [$deleted]);
        $ownjob = $this->create_job('Job of the manager', [$deleted]);

        $manager = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('tool/capscheduler:view', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $manager->id, \context_system::instance()->id);
        $ownjob->set('recipientmode', job::RECIPIENTS_REPLACE);
        $ownjob->update();
        $ownjob->set_recipients([$manager->id]);
        $sink = $this->redirectMessages();

        $this->delete_category($deleted);
        $this->runAdhocTasks('\tool_capscheduler\task\send_notification');

        $messages = [];
        foreach ($sink->get_messages() as $message) {
            $messages[(int) $message->useridto] = $message->fullmessagehtml;
        }
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Job of the global recipients', $messages[(int) get_admin()->id]);
        $this->assertStringNotContainsString('Job of the manager', $messages[(int) get_admin()->id]);
        $this->assertStringContainsString('Job of the manager', $messages[(int) $manager->id]);
        $this->assertStringNotContainsString('Job of the global recipients', $messages[(int) $manager->id]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Change details.

    /**
     * Only the changes of finished runs older than the retention period are deleted; the runs keep their numbers.
     */
    public function test_purge_details(): void {
        set_config('retention', 30, 'tool_capscheduler');
        $job = $this->create_job('Job', [$this->create_category('Category')]);
        $now = time();
        $old = $this->create_run($job, $now - 31 * DAYSECS);
        $recent = $this->create_run($job, $now - 29 * DAYSECS);
        $running = $this->create_run($job, 0, run::STATUS_RUNNING);
        // Without changes, e.g. a missed run: it stays as it is.
        $empty = run::start($job, run::ORIGIN_SCHEDULE);
        $empty->finish(run::STATUS_MISSED);

        $this->assertSame(1, cleanup::purge_details($now));

        $old = new run($old->get('id'));
        $this->assertTrue((bool) $old->get('detailspurged'));
        $this->assertSame([], change::get_for_run($old->get('id')));
        $this->assertSame(1, $old->get_counts()[change::RESULT_CHANGED]);
        $this->assertNotNull(undo::check($old));
        foreach ([$recent, $running, $empty] as $run) {
            $this->assertFalse((bool) (new run($run->get('id')))->get('detailspurged'));
        }
        $this->assertCount(1, change::get_for_run($recent->get('id')));

        // Nothing left to delete.
        $this->assertSame(0, cleanup::purge_details($now));
    }

    /**
     * With an unlimited retention period nothing is deleted.
     */
    public function test_purge_details_unlimited(): void {
        set_config('retention', 0, 'tool_capscheduler');
        $job = $this->create_job('Job', [$this->create_category('Category')]);
        $run = $this->create_run($job, time() - 3000 * DAYSECS);

        $this->assertSame(0, cleanup::purge_details(time()));
        $this->assertCount(1, change::get_for_run($run->get('id')));
    }

    /**
     * The nightly task deletes the old change details.
     */
    public function test_task(): void {
        set_config('retention', 30, 'tool_capscheduler');
        $job = $this->create_job('Job', [$this->create_category('Category')]);
        $run = $this->create_run($job, time() - 31 * DAYSECS);

        $this->expectOutputRegex('/Change details of 1 run/');
        (new \tool_capscheduler\task\daily_cleanup())->execute();

        $this->assertTrue((bool) (new run($run->get('id')))->get('detailspurged'));
    }
}
