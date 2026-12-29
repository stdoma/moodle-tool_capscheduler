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
 * Unit tests for the upcoming runs of the jobs.
 *
 * The tests follow the order of the methods in the class upcoming.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upcoming::class)]
final class upcoming_test extends \advanced_testcase {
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

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Get a fixed current time: today at 12:00 in the timezone of the site.
     *
     * Daily runs at 08:00 are then always a few hours away from the start and the end of a period.
     *
     * @return int Unix timestamp.
     */
    private function get_now(): int {
        return holiday::to_time(holiday::day_of(time())) + 12 * HOURSECS;
    }

    /**
     * Create a job with fixed run times.
     *
     * @param string $name Name of the job.
     * @param int[] $runtimes The run times.
     * @param bool $active Whether the job is active; set directly, without targets and rules.
     * @return job The job, as stored.
     */
    private function create_list_job(string $name, array $runtimes, bool $active = true): job {
        global $DB;

        $job = new job(0, (object) ['name' => $name, 'targetlevel' => CONTEXT_COURSECAT, 'scheduletype' => job::SCHEDULE_LIST]);
        $job->create();
        $job->set_runtimes($runtimes);
        $DB->set_field(job::TABLE, 'enabled', (int) $active, ['id' => $job->get('id')]);
        return new job($job->get('id'));
    }

    /**
     * Create a job that runs every day at 08:00, from today on.
     *
     * @param string $name Name of the job.
     * @param bool $active Whether the job is active; set directly, without targets and rules.
     * @return job The job, as stored.
     */
    private function create_daily_job(string $name, bool $active = true): job {
        global $DB;

        $job = new job(0, (object) [
            'name' => $name,
            'targetlevel' => CONTEXT_COURSECAT,
            'scheduletype' => job::SCHEDULE_INTERVAL,
            'intervaldays' => 1,
            'intervaltime' => 8 * HOURSECS,
            'startdate' => holiday::to_time(holiday::day_of($this->get_now())),
        ]);
        $job->create();
        $DB->set_field(job::TABLE, 'enabled', (int) $active, ['id' => $job->get('id')]);
        return new job($job->get('id'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Run times.

    /**
     * A daily job has one run time per day of the period, each with its day and its pre-warning.
     */
    public function test_get_runs_interval(): void {
        $now = $this->get_now();
        $job = $this->create_daily_job('Daily');

        $runs = upcoming::get_runs($now, 7);

        $this->assertCount(7, $runs);
        $previousday = holiday::day_of($now);
        foreach ($runs as $run) {
            $this->assertEquals($job->get('id'), $run->job->get('id'));
            $this->assertGreaterThan($now, $run->time);
            $this->assertLessThanOrEqual($now + 7 * DAYSECS, $run->time);
            $this->assertSame(holiday::day_of($run->time), $run->day);
            $this->assertGreaterThan($previousday, $run->day);
            $this->assertTrue($run->active);
            $this->assertSame(prewarning::get_warntime($run->time), $run->warntime);
            $previousday = $run->day;
        }
    }

    /**
     * A job with fixed run times only has the run times within the period.
     */
    public function test_get_runs_list(): void {
        $now = $this->get_now();
        $this->create_list_job('List', [$now - DAYSECS, $now + DAYSECS, $now + 3 * DAYSECS, $now + 40 * DAYSECS]);

        $runs = upcoming::get_runs($now, 30);

        $this->assertSame([$now + DAYSECS, $now + 3 * DAYSECS], array_column($runs, 'time'));
    }

    /**
     * Inactive jobs are included, without pre-warning; also jobs with pre-warnings turned off have none.
     */
    public function test_get_runs_without_warning(): void {
        $now = $this->get_now();
        $this->create_list_job('Inactive', [$now + DAYSECS], false);
        $this->create_list_job('No warning', [$now + 2 * DAYSECS]);
        set_config('prewarning', 0, 'tool_capscheduler');

        $runs = upcoming::get_runs($now, 7);

        $this->assertCount(2, $runs);
        $this->assertFalse($runs[0]->active);
        $this->assertNull($runs[0]->warntime);
        $this->assertTrue($runs[1]->active);
        $this->assertNull($runs[1]->warntime);
    }

    /**
     * Archived jobs and jobs without schedule are left out.
     */
    public function test_get_runs_excluded(): void {
        global $DB;

        $now = $this->get_now();
        $archived = $this->create_list_job('Archived', [$now + DAYSECS], false);
        $DB->set_field(job::TABLE, 'archived', 1, ['id' => $archived->get('id')]);
        $job = new job(0, (object) ['name' => 'None', 'targetlevel' => CONTEXT_COURSECAT, 'scheduletype' => job::SCHEDULE_NONE]);
        $job->create();

        $this->assertSame([], upcoming::get_runs($now, 90));
    }

    /**
     * The run times are ordered by time, and at the same time by the name of the job, ignoring the case.
     */
    public function test_get_runs_order(): void {
        $now = $this->get_now();
        $this->create_list_job('Bravo', [$now + DAYSECS, $now + 2 * DAYSECS]);
        $this->create_list_job('alpha', [$now + 2 * DAYSECS]);
        $this->create_list_job('Charlie', [$now + HOURSECS]);

        $runs = upcoming::get_runs($now, 7);

        $order = array_map(fn(\stdClass $run): string => $run->job->get('name') . '@' . ($run->time - $now), $runs);
        $this->assertSame([
            'Charlie@' . HOURSECS,
            'Bravo@' . DAYSECS,
            'alpha@' . 2 * DAYSECS,
            'Bravo@' . 2 * DAYSECS,
        ], $order);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Choices of the page.

    /**
     * A run time is shown if it is within the chosen period and matches the chosen jobs.
     */
    public function test_is_shown(): void {
        $now = $this->get_now();
        $active = (object) ['time' => $now + 10 * DAYSECS, 'active' => true];
        $inactive = (object) ['time' => $now + DAYSECS, 'active' => false];

        $this->assertFalse(upcoming::is_shown($active, $now, 7, 'all'));
        $this->assertTrue(upcoming::is_shown($active, $now, 30, 'all'));
        $this->assertTrue(upcoming::is_shown($active, $now, 30, 'active'));
        $this->assertFalse(upcoming::is_shown($active, $now, 30, 'inactive'));

        $this->assertTrue(upcoming::is_shown($inactive, $now, 7, 'all'));
        $this->assertFalse(upcoming::is_shown($inactive, $now, 7, 'active'));
        $this->assertTrue(upcoming::is_shown($inactive, $now, 7, 'inactive'));
    }
}
