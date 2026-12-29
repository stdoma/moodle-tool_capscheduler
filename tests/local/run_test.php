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
 * Unit tests for the runs of jobs.
 *
 * The tests follow the order of the methods in the class run.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(run::class)]
final class run_test extends \advanced_testcase {
    /**
     * Reset the database after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create and save a job.
     *
     * @return job The saved job.
     */
    private function create_job(): job {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        return $job->create();
    }

    /**
     * start() saves a running run with the name of the job; runs by the schedule and on the command line have no user.
     */
    public function test_start(): void {
        $this->setAdminUser();
        $job = $this->create_job();

        $run = run::start($job, run::ORIGIN_MANUAL);
        $this->assertNotEmpty($run->get('id'));
        $this->assertSame('Job', $run->get('jobname'));
        $this->assertEquals(run::STATUS_RUNNING, $run->get('status'));
        $this->assertEquals(get_admin()->id, $run->get('userid'));
        $this->assertNull($run->get('timescheduled'));

        $scheduled = run::start($job, run::ORIGIN_SCHEDULE, 1800000000);
        $this->assertNull($scheduled->get('userid'));
        $this->assertEquals(1800000000, $scheduled->get('timescheduled'));

        $this->assertNull(run::start($job, run::ORIGIN_CLI)->get('userid'));
    }

    /**
     * finish() sets the status, message and end time once.
     */
    public function test_finish(): void {
        $run = run::start($this->create_job(), run::ORIGIN_MANUAL);
        $run->finish(run::STATUS_SUCCESS, 'Done');

        $run = new run($run->get('id'));
        $this->assertEquals(run::STATUS_SUCCESS, $run->get('status'));
        $this->assertSame('Done', $run->get('message'));
        $this->assertNotNull($run->get('timefinished'));

        $this->expectException(\coding_exception::class);
        $run->finish(run::STATUS_FAILED);
    }

    /**
     * finish() does not accept the status "running".
     */
    public function test_finish_running(): void {
        $run = run::start($this->create_job(), run::ORIGIN_MANUAL);

        $this->expectException(\coding_exception::class);
        $run->finish(run::STATUS_RUNNING);
    }

    /**
     * has_failed() is true for failed, aborted and missed runs only.
     */
    public function test_has_failed(): void {
        $job = $this->create_job();

        $run = run::start($job, run::ORIGIN_MANUAL);
        $this->assertFalse($run->has_failed());
        $run->finish(run::STATUS_ABORTED, 'Errors');
        $this->assertTrue($run->has_failed());

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->finish(run::STATUS_SUCCESS);
        $this->assertFalse($run->has_failed());
    }

    /**
     * set_counts() keeps the number of changes per result until finish() saves them; get_counts() and
     * get_change_count() read them.
     */
    public function test_counts(): void {
        $run = run::start($this->create_job(), run::ORIGIN_MANUAL);
        $this->assertSame(0, $run->get_change_count());

        $run->set_counts([change::RESULT_CHANGED => 3, change::RESULT_SKIPPED => 1]);
        $run->finish(run::STATUS_SUCCESS);

        $run = new run($run->get('id'));
        $this->assertSame([
            change::RESULT_CHANGED => 3,
            change::RESULT_UNCHANGED => 0,
            change::RESULT_SKIPPED => 1,
            change::RESULT_ERROR => 0,
        ], $run->get_counts());
        $this->assertSame(4, $run->get_change_count());
    }

    /**
     * get_last_for_job() returns the run started last, or null.
     */
    public function test_get_last_for_job(): void {
        $job = $this->create_job();
        $this->assertNull(run::get_last_for_job($job->get('id')));

        run::start($job, run::ORIGIN_MANUAL);
        $last = run::start($job, run::ORIGIN_MANUAL);
        $this->assertEquals($last->get('id'), run::get_last_for_job($job->get('id'))->get('id'));
    }

    /**
     * get_result_message() names the number of changes of a successful run and the error of a failed run.
     */
    public function test_get_result_message(): void {
        $job = $this->create_job();

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->set_counts([change::RESULT_CHANGED => 1]);
        $run->finish(run::STATUS_SUCCESS);
        $expected = get_string('run_done', 'tool_capscheduler', (object) [
            'name' => 'Job',
            'message' => '',
            'changed' => 1,
            'unchanged' => 0,
        ]);
        $this->assertSame($expected, $run->get_result_message());

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->finish(run::STATUS_FAILED, 'Database error');
        $this->assertStringContainsString('Database error', $run->get_result_message());
    }

    /**
     * get_summary() names the number of changes of a successful run and gives the message of other runs.
     */
    public function test_get_summary(): void {
        $job = $this->create_job();

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->finish(run::STATUS_SUCCESS);
        $this->assertSame(get_string('run_summary_none', 'tool_capscheduler'), $run->get_summary());

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->set_counts([change::RESULT_CHANGED => 1]);
        $run->finish(run::STATUS_SUCCESS);
        $this->assertSame('1 ' . get_string('run_change_changed', 'tool_capscheduler'), $run->get_summary());

        $run = run::start($job, run::ORIGIN_MANUAL);
        $run->finish(run::STATUS_FAILED, '<b>Error</b>');
        $this->assertSame(s('<b>Error</b>'), $run->get_summary());
    }

    /**
     * get_status_name() names the status of the run.
     */
    public function test_get_status_name(): void {
        $run = run::start($this->create_job(), run::ORIGIN_MANUAL);
        $this->assertSame(get_string('run_status_running', 'tool_capscheduler'), $run->get_status_name());
    }

    /**
     * get_origin_name() names every origin.
     */
    public function test_get_origin_name(): void {
        $this->assertSame(get_string('run_origin_schedule', 'tool_capscheduler'), run::get_origin_name(run::ORIGIN_SCHEDULE));
        $this->assertSame(get_string('run_origin_manual', 'tool_capscheduler'), run::get_origin_name(run::ORIGIN_MANUAL));
        $this->assertSame(get_string('run_origin_undo', 'tool_capscheduler'), run::get_origin_name(run::ORIGIN_UNDO));
        $this->assertSame(get_string('run_origin_cli', 'tool_capscheduler'), run::get_origin_name(run::ORIGIN_CLI));
    }

    /**
     * is_started_by_user() is only true for manual runs and undo.
     */
    public function test_is_started_by_user(): void {
        $this->assertFalse(run::is_started_by_user(run::ORIGIN_SCHEDULE));
        $this->assertTrue(run::is_started_by_user(run::ORIGIN_MANUAL));
        $this->assertTrue(run::is_started_by_user(run::ORIGIN_UNDO));
        $this->assertFalse(run::is_started_by_user(run::ORIGIN_CLI));
    }

    /**
     * get_trigger_name() names the origin and, for manual runs, the user.
     */
    public function test_get_trigger_name(): void {
        $this->setAdminUser();
        $job = $this->create_job();

        $this->assertSame(
            get_string('run_origin_schedule', 'tool_capscheduler'),
            run::start($job, run::ORIGIN_SCHEDULE)->get_trigger_name()
        );
        $this->assertStringContainsString(fullname(get_admin()), run::start($job, run::ORIGIN_MANUAL)->get_trigger_name());
        $this->assertSame(
            get_string('run_origin_cli', 'tool_capscheduler'),
            run::start($job, run::ORIGIN_CLI)->get_trigger_name()
        );
    }
}
