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
 * Unit tests for the pre-warnings before scheduled runs.
 *
 * The tests follow the order of the methods in the class prewarning,
 * followed by the scheduled task that sends them.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(prewarning::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\task\run_jobs::class)]
final class prewarning_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin, with pre-warnings 24 hours before a run.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('prewarning', 1, 'tool_capscheduler');
        set_config('prewarninglead', DAYSECS, 'tool_capscheduler');
    }

    /**
     * Create an active job with a course category as target, a rule for the role student and a fixed next run.
     *
     * @param int $nextrun The next run; stored directly, like the scheduled task does.
     * @param array $fields Further fields of the job, e.g. warnmode.
     * @return job The job, as stored.
     */
    private function create_job(int $nextrun, array $fields = []): job {
        global $DB;

        $defaults = ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT, 'scheduletype' => job::SCHEDULE_LIST];
        $job = new job(0, (object) array_merge($defaults, $fields));
        $job->create();
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        target::add_to_job($job->get('id'), [$context->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        $job->set_runtimes([$nextrun]);
        $job->activate();
        $DB->set_field(job::TABLE, 'nextrun', $nextrun, ['id' => $job->get('id')]);
        return new job($job->get('id'));
    }

    /**
     * Get the data of the queued pre-warnings.
     *
     * @return \stdClass[] Data of the notifications, as queued for the recipients.
     */
    private function get_queued(): array {
        $queued = [];
        foreach (\core\task\manager::get_adhoc_tasks('\tool_capscheduler\task\send_notification') as $task) {
            $customdata = $task->get_custom_data();
            if ($customdata->name === 'prewarning') {
                $queued[] = $customdata->data;
            }
        }
        return $queued;
    }

    /**
     * The setting of the job wins over the global setting.
     */
    public function test_is_enabled(): void {
        $global = new job(0, (object) ['warnmode' => job::WARN_GLOBAL]);
        $on = new job(0, (object) ['warnmode' => job::WARN_ON]);
        $off = new job(0, (object) ['warnmode' => job::WARN_OFF]);

        $this->assertTrue(prewarning::is_enabled($global));
        $this->assertTrue(prewarning::is_enabled($on));
        $this->assertFalse(prewarning::is_enabled($off));

        set_config('prewarning', 0, 'tool_capscheduler');
        $this->assertFalse(prewarning::is_enabled($global));
        $this->assertTrue(prewarning::is_enabled($on));
    }

    /**
     * The pre-warning is sent the lead time before the run; on a weekend on the Friday before, at the same time.
     */
    public function test_get_warntime(): void {
        $this->setTimezone('Europe/Berlin');
        $time = fn(string $date): int => (new \DateTimeImmutable($date, new \DateTimeZone('Europe/Berlin')))->getTimestamp();

        // Wednesday: Tuesday before.
        $this->assertSame($time('2027-01-05 10:00'), prewarning::get_warntime($time('2027-01-06 10:00')));
        // Sunday: Friday before.
        $this->assertSame($time('2027-01-08 10:00'), prewarning::get_warntime($time('2027-01-10 10:00')));
        // Monday: the warning would be on Sunday, so it is sent on Friday.
        $this->assertSame($time('2027-01-08 08:00'), prewarning::get_warntime($time('2027-01-11 08:00')));
    }

    /**
     * Considered holidays are skipped like weekends; ignored holidays count as working days.
     */
    public function test_get_warntime_holidays(): void {
        $this->setTimezone('Europe/Berlin');
        $time = fn(string $date): int => (new \DateTimeImmutable($date, new \DateTimeZone('Europe/Berlin')))->getTimestamp();
        holiday::add_days([20270108 => 'Considered', 20270105 => 'Ignored'], [20270105 => 0]);

        // Monday: Sunday, Saturday and the holiday on Friday are skipped, so the warning is sent on Thursday.
        $this->assertSame($time('2027-01-07 08:00'), prewarning::get_warntime($time('2027-01-11 08:00')));
        // Wednesday: the ignored holiday on Tuesday counts as working day.
        $this->assertSame($time('2027-01-05 10:00'), prewarning::get_warntime($time('2027-01-06 10:00')));
    }

    /**
     * Due are active jobs within the lead time that were not announced yet and do not have pre-warnings turned off.
     */
    public function test_get_due_jobs(): void {
        $now = time();
        $due = $this->create_job($now + 2 * HOURSECS);
        $this->create_job($now + 10 * DAYSECS);
        $this->create_job($now + 2 * HOURSECS, ['warnmode' => job::WARN_OFF]);
        $announced = $this->create_job($now + 2 * HOURSECS);
        prewarning::send($announced, $now);

        $ids = array_map(fn(job $job): int => (int) $job->get('id'), prewarning::get_due_jobs($now));

        $this->assertSame([(int) $due->get('id')], $ids);
    }

    /**
     * send() queues the pre-warning with the precheck result and stores the announced run time.
     */
    public function test_send(): void {
        $now = time();
        $job = $this->create_job($now + 2 * HOURSECS);

        prewarning::send($job, $now);

        $queued = $this->get_queued();
        $this->assertCount(1, $queued);
        $this->assertEquals($now + 2 * HOURSECS, $queued[0]->runtime);
        $this->assertNull($queued[0]->previous);
        $this->assertEquals(precheck::STATUS_OK, $queued[0]->status);
        $this->assertEquals(1, $queued[0]->counts[precheck::STATUS_OK]);
        $this->assertEquals($now + 2 * HOURSECS, (new job($job->get('id')))->get('warnsentfor'));
    }

    /**
     * If the announced run time changes before it has come, the new pre-warning names the run time announced before.
     */
    public function test_send_changed(): void {
        global $DB;
        $now = time();
        $job = $this->create_job($now + 2 * HOURSECS);
        prewarning::send($job, $now);

        $DB->set_field(job::TABLE, 'nextrun', $now + 3 * HOURSECS, ['id' => $job->get('id')]);
        prewarning::send(new job($job->get('id')), $now);

        $queued = $this->get_queued();
        $this->assertCount(2, $queued);
        $previous = array_filter(array_map(fn(\stdClass $data): ?int => $data->previous, $queued));
        $this->assertSame([$now + 2 * HOURSECS], array_values($previous));
    }

    /**
     * The subject shows the result of the precheck and a changed run time.
     */
    public function test_build_message(): void {
        $data = (object) [
            'jobid' => 1,
            'name' => 'Job',
            'runtime' => time() + HOURSECS,
            'previous' => null,
            'status' => precheck::STATUS_OK,
            'counts' => [1, 0, 0, 0],
            'joberrors' => 0,
        ];
        $time = userdate($data->runtime, get_string('strftimedatetime', 'langconfig'));
        $a = (object) ['name' => 'Job', 'time' => $time];

        $message = prewarning::build_message($data);
        $this->assertSame(get_string('message_prewarning_subject', 'tool_capscheduler', $a), $message->subject);

        $data->status = precheck::STATUS_WARNING;
        $message = prewarning::build_message($data);
        $this->assertSame(get_string('message_prewarning_subject_warning', 'tool_capscheduler', $a), $message->subject);
        $this->assertStringContainsString(get_string('message_prewarning_warning', 'tool_capscheduler'), $message->html);

        $data->status = precheck::STATUS_ERROR;
        $data->previous = time() + 2 * HOURSECS;
        $message = prewarning::build_message($data);
        $this->assertStringStartsWith(get_string('message_prewarning_subject_error', 'tool_capscheduler', $a), $message->subject);
        $this->assertStringEndsWith(get_string('message_prewarning_subject_changed', 'tool_capscheduler'), $message->subject);
        $this->assertStringContainsString(get_string('message_prewarning_error', 'tool_capscheduler'), $message->html);
    }

    /**
     * The scheduled task sends a due pre-warning once.
     */
    public function test_task_sends_prewarning(): void {
        $this->create_job(time() + 2 * HOURSECS);

        $this->expectOutputRegex('/pre-warning sent/');
        (new \tool_capscheduler\task\run_jobs())->execute();
        (new \tool_capscheduler\task\run_jobs())->execute();

        $this->assertCount(1, $this->get_queued());
    }
}
