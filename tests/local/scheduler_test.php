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
 * Unit tests for running the jobs according to their schedule.
 *
 * The tests follow the order of the methods in the class scheduler, followed
 * by the scheduled task that uses it. The private methods are tested through
 * run_job().
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(scheduler::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\task\run_jobs::class)]
final class scheduler_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create an active job with fixed run times, a course category as target and a rule for the role student.
     *
     * At least one run time must be in the future, otherwise the job cannot be activated.
     *
     * @param int[] $runtimes Fixed run times.
     * @return array The job and the context of the category.
     */
    private function create_job(array $runtimes): array {
        global $DB;

        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT, 'scheduletype' => job::SCHEDULE_LIST]);
        $job->create();
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        target::add_to_job($job->get('id'), [$context->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        $job->set_runtimes($runtimes);
        $job->activate();
        return [$job, $context];
    }

    /**
     * Make a run time of a job due by storing it as next run, and get the job as stored.
     *
     * @param job $job The job.
     * @param int $nextrun The next run.
     * @return job The job, reloaded.
     */
    private function set_due(job $job, int $nextrun): job {
        global $DB;

        $DB->set_field(job::TABLE, 'nextrun', $nextrun, ['id' => $job->get('id')]);
        return new job($job->get('id'));
    }

    /**
     * Get the stored permission of the rule in a context.
     *
     * @param \context $context The context.
     * @return int|false The permission, or false if there is no override.
     */
    private function get_override(\context $context) {
        global $DB;

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        return $DB->get_field('role_capabilities', 'permission', [
            'contextid' => $context->id,
            'roleid' => $roleid,
            'capability' => 'enrol/self:unenrolself',
        ]);
    }

    /**
     * Runs that are still running without anybody working on them are marked as failed; finished runs stay as they are.
     */
    public function test_fail_interrupted_runs(): void {
        [$job] = $this->create_job([time() + DAYSECS]);
        $interrupted = run::start($job, run::ORIGIN_MANUAL);
        $finished = run::start($job, run::ORIGIN_MANUAL);
        $finished->finish(run::STATUS_SUCCESS);

        $failed = scheduler::fail_interrupted_runs();

        $this->assertCount(1, $failed);
        $this->assertEquals($interrupted->get('id'), $failed[0]->get('id'));
        $run = new run($interrupted->get('id'));
        $this->assertEquals(run::STATUS_FAILED, $run->get('status'));
        $this->assertSame(get_string('run_message_interrupted', 'tool_capscheduler'), $run->get('message'));
        $this->assertEquals(run::STATUS_SUCCESS, (new run($finished->get('id')))->get('status'));
    }

    /**
     * Only active, not archived jobs with a due next run are returned, the one due longest first.
     */
    public function test_get_due_jobs(): void {
        $now = time();
        [$later] = $this->create_job([$now + DAYSECS]);
        [$due] = $this->create_job([$now + DAYSECS]);
        [$duelonger] = $this->create_job([$now + DAYSECS]);
        [$inactive] = $this->create_job([$now + DAYSECS]);
        $this->set_due($due, $now - MINSECS);
        $this->set_due($duelonger, $now - HOURSECS);
        $this->set_due($inactive, $now - MINSECS);
        job::deactivate($inactive->get('id'));

        $ids = array_map(fn(job $job): int => (int) $job->get('id'), scheduler::get_due_jobs($now));

        $this->assertSame([(int) $duelonger->get('id'), (int) $due->get('id')], $ids);
        $this->assertNotContains((int) $later->get('id'), $ids);
    }

    /**
     * A due run is carried out with its planned time, and the next run is calculated.
     */
    public function test_run_job(): void {
        $now = time();
        [$job, $context] = $this->create_job([$now - MINSECS, $now + DAYSECS]);
        $job = $this->set_due($job, $now - MINSECS);

        $runs = scheduler::run_job($job, $now);

        $this->assertCount(1, $runs);
        $this->assertEquals(run::STATUS_SUCCESS, $runs[0]->get('status'));
        $this->assertEquals(run::ORIGIN_SCHEDULE, $runs[0]->get('origin'));
        $this->assertEquals($now - MINSECS, $runs[0]->get('timescheduled'));
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($context));
        $this->assertEquals($now + DAYSECS, (new job($job->get('id')))->get('nextrun'));
    }

    /**
     * Nothing happens if the next run is not due yet.
     */
    public function test_run_job_not_due(): void {
        [$job, $context] = $this->create_job([time() + DAYSECS]);

        $this->assertSame([], scheduler::run_job(new job($job->get('id')), time()));
        $this->assertFalse($this->get_override($context));
    }

    /**
     * A run that cannot start within the maximum delay is logged as missed, and nothing is changed.
     */
    public function test_run_job_missed(): void {
        $now = time();
        set_config('maxdelay', MINSECS, 'tool_capscheduler');
        [$job, $context] = $this->create_job([$now - HOURSECS, $now + DAYSECS]);
        $job = $this->set_due($job, $now - HOURSECS);

        $runs = scheduler::run_job($job, $now);

        $this->assertCount(1, $runs);
        $this->assertEquals(run::STATUS_MISSED, $runs[0]->get('status'));
        $this->assertEquals($now - HOURSECS, $runs[0]->get('timescheduled'));
        $this->assertFalse($this->get_override($context));
        $this->assertEquals($now + DAYSECS, (new job($job->get('id')))->get('nextrun'));
    }

    /**
     * If several run times passed, the earlier ones are logged as missed and only the last one is carried out.
     */
    public function test_run_job_several_due(): void {
        $now = time();
        [$job, $context] = $this->create_job([$now - 3 * HOURSECS, $now - 2 * HOURSECS, $now - MINSECS, $now + DAYSECS]);
        $job = $this->set_due($job, $now - 3 * HOURSECS);

        $runs = scheduler::run_job($job, $now);

        $statuses = array_map(fn(run $run): int => (int) $run->get('status'), $runs);
        $this->assertSame([run::STATUS_MISSED, run::STATUS_MISSED, run::STATUS_SUCCESS], $statuses);
        $this->assertEquals($now - MINSECS, $runs[2]->get('timescheduled'));
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($context));
    }

    /**
     * The interval follows the schedule of the task; a disabled task has none.
     */
    public function test_get_task_interval(): void {
        $this->assertSame(5 * MINSECS, scheduler::get_task_interval());

        $task = \core\task\manager::get_scheduled_task(\tool_capscheduler\task\run_jobs::class);
        $task->set_minute('*');
        \core\task\manager::configure_scheduled_task($task);
        $this->assertSame(MINSECS, scheduler::get_task_interval());

        $task->set_minute('0');
        $task->set_hour('6,18');
        \core\task\manager::configure_scheduled_task($task);
        $this->assertSame(12 * HOURSECS, scheduler::get_task_interval());

        $task->set_disabled(true);
        \core\task\manager::configure_scheduled_task($task);
        $this->assertNull(scheduler::get_task_interval());
    }

    /**
     * Jobs with an own or global maximum delay shorter than the interval are found; archived jobs are left out.
     */
    public function test_get_jobs_with_short_maxdelay(): void {
        $jobs = [];
        foreach (['Own' => MINSECS, 'Global' => null, 'Long' => DAYSECS, 'Archived' => MINSECS] as $name => $maxdelay) {
            $record = (object) ['name' => $name, 'targetlevel' => CONTEXT_COURSECAT, 'maxdelay' => $maxdelay];
            $jobs[$name] = (new job(0, $record))->create();
        }
        $jobs['Archived']->archive();
        $names = fn(array $jobs): array => array_values(array_map(fn(job $job): string => $job->get('name'), $jobs));

        set_config('maxdelay', 4 * HOURSECS, 'tool_capscheduler');
        $this->assertSame(['Own'], $names(scheduler::get_jobs_with_short_maxdelay(5 * MINSECS)));

        set_config('maxdelay', MINSECS, 'tool_capscheduler');
        $this->assertSame(['Global', 'Own'], $names(scheduler::get_jobs_with_short_maxdelay(5 * MINSECS)));
    }

    /**
     * The scheduled task marks interrupted runs as failed and carries out the due jobs.
     */
    public function test_task_run_jobs(): void {
        $now = time();
        [$job, $context] = $this->create_job([$now - MINSECS, $now + DAYSECS]);
        $this->set_due($job, $now - MINSECS);
        $interrupted = run::start($job, run::ORIGIN_MANUAL);

        $this->expectOutputRegex('/marked as failed.*Successful/s');
        (new \tool_capscheduler\task\run_jobs())->execute();

        $this->assertEquals(run::STATUS_FAILED, (new run($interrupted->get('id')))->get('status'));
        $this->assertEquals(CAP_PROHIBIT, $this->get_override($context));
    }
}
