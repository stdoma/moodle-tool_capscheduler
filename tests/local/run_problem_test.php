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
 * Unit tests for the handling of problems with runs: notifications and automatic deactivation.
 *
 * The tests follow the order of the methods in the class run_problem.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(run_problem::class)]
final class run_problem_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin, with deactivation after 3 failures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('failurelimit', 3, 'tool_capscheduler');
    }

    /**
     * Create an active job with fixed run times, a course category as target and a rule for the role student.
     *
     * @param int[] $runtimes Fixed run times; at least one in the future.
     * @return job The job.
     */
    private function create_job(array $runtimes = []): job {
        global $DB;

        $runtimes = $runtimes ?: [time() + DAYSECS];
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT, 'scheduletype' => job::SCHEDULE_LIST]);
        $job->create();
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        target::add_to_job($job->get('id'), [$context->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        $job->set_runtimes($runtimes);
        $job->activate();
        return new job($job->get('id'));
    }

    /**
     * Log a finished run of a job.
     *
     * @param job $job The job.
     * @param int $status Status of the run, one of run::STATUS_*.
     * @param int $origin What started the run, one of run::ORIGIN_*.
     * @return run The finished run.
     */
    private function finish_run(job $job, int $status, int $origin = run::ORIGIN_SCHEDULE): run {
        $run = run::start($job, $origin, $origin === run::ORIGIN_SCHEDULE ? time() : null);
        $run->finish($status, 'Something went wrong');
        return $run;
    }

    /**
     * Get the data of the queued notifications about problems with runs.
     *
     * @return \stdClass[] Data of the notifications, as queued for the recipients.
     */
    private function get_queued(): array {
        $queued = [];
        foreach (\core\task\manager::get_adhoc_tasks('\tool_capscheduler\task\send_notification') as $task) {
            $customdata = $task->get_custom_data();
            if ($customdata->name === 'runproblem') {
                $queued[] = $customdata->data;
            }
        }
        return $queued;
    }

    /**
     * Failed and aborted runs are reported, whatever started them; successful runs are not.
     */
    public function test_handle_finished(): void {
        $job = $this->create_job();

        $this->finish_run($job, run::STATUS_SUCCESS);
        $this->assertCount(0, $this->get_queued());

        $failed = $this->finish_run($job, run::STATUS_FAILED, run::ORIGIN_MANUAL);
        $this->finish_run($job, run::STATUS_ABORTED, run::ORIGIN_UNDO);

        $queued = $this->get_queued();
        $this->assertCount(2, $queued);
        $statuses = array_map(fn(\stdClass $data): int => $data->status, $queued);
        sort($statuses);
        $this->assertSame([run::STATUS_FAILED, run::STATUS_ABORTED], $statuses);
        $byrun = array_column($queued, null, 'runid');
        $this->assertSame('Something went wrong', $byrun[$failed->get('id')]->message);
        $this->assertSame(0, $byrun[$failed->get('id')]->deactivated);
    }

    /**
     * After the limit of failed or aborted runs by the schedule in a row, the job is deactivated and the run gets a note.
     */
    public function test_deactivate_if_failing(): void {
        $job = $this->create_job();
        $sink = $this->redirectEvents();

        $this->finish_run($job, run::STATUS_FAILED);
        $this->finish_run($job, run::STATUS_ABORTED);
        // Missed and manual runs neither count nor reset the counter.
        $this->finish_run($job, run::STATUS_MISSED);
        $this->finish_run($job, run::STATUS_FAILED, run::ORIGIN_MANUAL);
        $this->assertTrue((bool) (new job($job->get('id')))->get('enabled'));

        $last = $this->finish_run($job, run::STATUS_FAILED);

        $this->assertFalse((bool) (new job($job->get('id')))->get('enabled'));
        $this->assertStringContainsString(
            get_string('run_message_deactivated', 'tool_capscheduler', 3),
            (new run($last->get('id')))->get('message')
        );
        $events = array_filter($sink->get_events(), fn($event): bool => $event instanceof \tool_capscheduler\event\job_deactivated);
        $this->assertCount(1, $events);
        $this->assertSame(3, reset($events)->other['failures']);
        $queued = array_column($this->get_queued(), null, 'runid');
        $this->assertSame(3, $queued[$last->get('id')]->deactivated);
    }

    /**
     * A successful run by the schedule resets the counter; with the limit 0 a job is never deactivated.
     */
    public function test_deactivate_if_failing_reset_and_off(): void {
        $job = $this->create_job();
        $this->finish_run($job, run::STATUS_FAILED);
        $this->finish_run($job, run::STATUS_FAILED);
        $this->finish_run($job, run::STATUS_SUCCESS);
        $this->finish_run($job, run::STATUS_FAILED);
        $this->assertTrue((bool) (new job($job->get('id')))->get('enabled'));

        set_config('failurelimit', 0, 'tool_capscheduler');
        $this->finish_run($job, run::STATUS_FAILED);
        $this->finish_run($job, run::STATUS_FAILED);
        $this->assertTrue((bool) (new job($job->get('id')))->get('enabled'));
    }

    /**
     * Run times missed in one run of the scheduled task are reported in one notification per job.
     */
    public function test_report_missed(): void {
        global $DB;
        $now = time();
        set_config('maxdelay', MINSECS, 'tool_capscheduler');
        $job = $this->create_job([$now - 3 * HOURSECS, $now - 2 * HOURSECS, $now + DAYSECS]);
        $DB->set_field(job::TABLE, 'nextrun', $now - 3 * HOURSECS, ['id' => $job->get('id')]);

        scheduler::run_job(new job($job->get('id')), $now);

        $queued = $this->get_queued();
        $this->assertCount(1, $queued);
        $this->assertEquals(run::STATUS_MISSED, $queued[0]->status);
        $this->assertSame([$now - 3 * HOURSECS, $now - 2 * HOURSECS], $queued[0]->times);
    }

    /**
     * The subject shows what happened and whether the job was deactivated; an aborted run links to the precheck.
     */
    public function test_build_message(): void {
        $data = (object) [
            'jobid' => 1,
            'name' => 'Job',
            'runid' => 2,
            'status' => run::STATUS_FAILED,
            'origin' => run::ORIGIN_SCHEDULE,
            'timescheduled' => time(),
            'timestarted' => time(),
            'message' => 'Something went wrong',
            'deactivated' => 0,
        ];
        $message = run_problem::build_message($data);
        $this->assertSame(get_string('message_runproblem_subject_failed', 'tool_capscheduler', 'Job'), $message->subject);
        $this->assertStringContainsString('Something went wrong', $message->html);

        $data->status = run::STATUS_ABORTED;
        $data->deactivated = 3;
        $message = run_problem::build_message($data);
        $subject = get_string('message_runproblem_subject_aborted', 'tool_capscheduler', 'Job');
        $this->assertStringStartsWith($subject, $message->subject);
        $this->assertStringEndsWith(get_string('message_runproblem_subject_deactivated', 'tool_capscheduler'), $message->subject);
        $this->assertStringContainsString('precheck.php', $message->html);

        $missed = (object) [
            'jobid' => 1,
            'name' => 'Job',
            'status' => run::STATUS_MISSED,
            'times' => [time()],
            'maxdelay' => MINSECS,
        ];
        $message = run_problem::build_message($missed);
        $this->assertSame(get_string('message_runproblem_subject_missed', 'tool_capscheduler', 'Job'), $message->subject);
        $this->assertStringContainsString(get_string('message_runproblem_missed_cron', 'tool_capscheduler'), $message->html);
    }
}
