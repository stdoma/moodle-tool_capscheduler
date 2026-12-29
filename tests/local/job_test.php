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
 * Unit tests for the job persistent.
 *
 * Covers the activation rules (new jobs are inactive, configuration changes
 * deactivate a job, runtime changes do not) and the validation of the job
 * properties.
 *
 * Run with:
 * vendor/bin/phpunit --filter tool_capscheduler\\local\\job_test
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(job::class)]
final class job_test extends \advanced_testcase {
    /**
     * Create and save a minimal valid job.
     *
     * The job is created with enabled = 1 on purpose, to show that
     * before_create() overrides it.
     *
     * @return job The saved job.
     */
    private function create_job(): job {
        $job = new job(0, (object) [
            'name' => 'Test job',
            'targetlevel' => CONTEXT_COURSECAT,
            'enabled' => 1,
        ]);
        return $job->create();
    }

    /**
     * Reload a job from the database, to check what was really stored.
     *
     * @param job $job The job to reload.
     * @return job The job as stored in the database.
     */
    private function reload(job $job): job {
        return job::get_record(['id' => $job->get('id')]);
    }

    /**
     * Give a job a target and/or a rule, so it can be activated.
     *
     * @param job $job The job.
     * @param bool $withtarget Add a course category as target.
     * @param bool $withrule Add a rule for the role student.
     * @param bool $withschedule Add a fixed run time one day ahead.
     */
    private function add_content(job $job, bool $withtarget = true, bool $withrule = true, bool $withschedule = true): void {
        global $DB;

        if ($withtarget) {
            $category = $this->getDataGenerator()->create_category();
            target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        }
        if ($withrule) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
            rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        }
        if ($withschedule) {
            $job->set('scheduletype', job::SCHEDULE_LIST);
            $job->update();
            $job->set_runtimes([time() + DAYSECS]);
        }
    }

    /**
     * Get a Unix timestamp for a local date and time in Berlin.
     *
     * @param string $datetime Date and time, e.g. '2026-03-23 08:00'.
     * @return int Unix timestamp.
     */
    private function berlin(string $datetime): int {
        return (new \DateTime($datetime, new \DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    /**
     * Jobs for the system context are rejected, only categories and courses are allowed.
     */
    public function test_system_context_not_allowed(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) ['name' => 'Invalid', 'targetlevel' => CONTEXT_SYSTEM]);
        $job->create();
    }

    /**
     * A folder that does not exist is rejected.
     */
    public function test_folder_must_exist(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) ['name' => 'Folder', 'targetlevel' => CONTEXT_COURSECAT, 'folderid' => 999999]);
        $job->create();
    }

    /**
     * A name consisting only of whitespace is rejected.
     */
    public function test_empty_name_not_allowed(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) ['name' => '   ', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
    }

    /**
     * An interval schedule without the number of days is rejected.
     */
    public function test_interval_requires_days(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) [
            'name' => 'Interval',
            'targetlevel' => CONTEXT_COURSECAT,
            'scheduletype' => job::SCHEDULE_INTERVAL,
            'intervaltime' => 8 * HOURSECS,
            'startdate' => time(),
        ]);
        $job->create();
    }

    /**
     * An interval schedule with a time of day outside 00:00 to 23:59:59 is rejected.
     */
    public function test_interval_requires_valid_time(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) [
            'name' => 'Interval',
            'targetlevel' => CONTEXT_COURSECAT,
            'scheduletype' => job::SCHEDULE_INTERVAL,
            'intervaldays' => 1,
            'intervaltime' => DAYSECS,
            'startdate' => time(),
        ]);
        $job->create();
    }

    /**
     * An interval schedule without a start date is rejected.
     */
    public function test_interval_requires_startdate(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) [
            'name' => 'Interval',
            'targetlevel' => CONTEXT_COURSECAT,
            'scheduletype' => job::SCHEDULE_INTERVAL,
            'intervaldays' => 1,
            'intervaltime' => 8 * HOURSECS,
        ]);
        $job->create();
    }

    /**
     * An end date before the start date is rejected.
     */
    public function test_enddate_after_startdate(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $job = new job(0, (object) [
            'name' => 'Dates',
            'targetlevel' => CONTEXT_COURSECAT,
            'startdate' => time(),
            'enddate' => time() - DAYSECS,
        ]);
        $job->create();
    }

    /**
     * A new job is always inactive, even if enabled = 1 is passed in.
     */
    public function test_new_job_is_inactive(): void {
        $this->resetAfterTest();

        $job = $this->create_job();

        $this->assertFalse((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * Saving a job calculates its next run from the schedule.
     */
    public function test_save_calculates_nextrun(): void {
        $this->resetAfterTest();

        $job = $this->create_job();
        $this->assertNull($this->reload($job)->get('nextrun'));

        $job->set('scheduletype', job::SCHEDULE_INTERVAL);
        $job->set('intervaldays', 1);
        $job->set('intervaltime', 8 * HOURSECS);
        $job->set('startdate', time() + 2 * DAYSECS);
        $job->update();

        $nextrun = $this->reload($job)->get('nextrun');
        $this->assertNotNull($nextrun);
        $this->assertGreaterThan(time(), $nextrun);
    }

    /**
     * Saving a job without a change of the schedule keeps a due next run, so the scheduled task does not miss it.
     */
    public function test_save_keeps_due_nextrun(): void {
        global $DB;
        $this->resetAfterTest();
        $folder = new folder(0, (object) ['name' => 'WS 26/27']);
        $folder->create();
        $job = $this->create_job();
        $this->add_content($job);
        $job->activate();
        $due = time() - MINSECS;
        $DB->set_field(job::TABLE, 'nextrun', $due, ['id' => $job->get('id')]);

        $job = $this->reload($job);
        $job->set('folderid', $folder->get('id'));
        $job->update();

        $this->assertEquals($due, $this->reload($job)->get('nextrun'));
    }

    /**
     * Activating a job calculates its next run again, so run times passed while it was inactive do not count.
     */
    public function test_activate_calculates_nextrun(): void {
        global $DB;
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->add_content($job);
        $DB->set_field(job::TABLE, 'nextrun', time() - DAYSECS, ['id' => $job->get('id')]);

        $this->reload($job)->activate();

        $this->assertGreaterThan(time(), $this->reload($job)->get('nextrun'));
    }

    /**
     * Activating a job without changing anything else keeps it active.
     */
    public function test_activating_keeps_job_active(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $job->set('enabled', 1);
        $job->update();

        $this->assertTrue((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * Changing a configuration field (here: the name) deactivates an active job.
     */
    public function test_change_deactivates_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $job->set('enabled', 1);
        $job->update();

        $job->set('name', 'Renamed');
        $job->update();

        $this->assertFalse((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * Activating and changing a job in the same save leaves it inactive.
     */
    public function test_activate_and_change_leaves_job_inactive(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $job->set('enabled', 1);
        $job->set('name', 'Renamed');
        $job->update();

        $this->assertFalse((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * Changing a runtime field (here: nextrun) keeps an active job active.
     */
    public function test_runtime_change_keeps_job_active(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $job->set('enabled', 1);
        $job->update();

        $job->set('nextrun', time() + DAYSECS);
        $job->update();

        $this->assertTrue((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * Moving a job to another folder keeps an active job active.
     */
    public function test_folder_change_keeps_job_active(): void {
        $this->resetAfterTest();
        $folder = new folder(0, (object) ['name' => 'WS 26/27']);
        $folder->create();
        $job = $this->create_job();
        $job->set('enabled', 1);
        $job->update();
        $this->assertTrue((bool) $this->reload($job)->get('enabled'));

        $job->set('folderid', $folder->get('id'));
        $job->update();

        $job = $this->reload($job);
        $this->assertEquals($folder->get('id'), $job->get('folderid'));
        $this->assertTrue((bool) $job->get('enabled'));
    }

    /**
     * The configuration of an archived job cannot be changed.
     */
    public function test_archived_job_cannot_be_changed(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $job->archive();

        $job = $this->reload($job);
        $job->set('name', 'Changed');
        $this->expectException(\moodle_exception::class);
        $job->update();
    }

    /**
     * Only archived jobs can be deleted.
     */
    public function test_delete_requires_archive(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $this->expectException(\moodle_exception::class);
        $job->delete();
    }

    /**
     * Deleting an archived job deletes its targets, rules and history as well.
     */
    public function test_delete_removes_content(): void {
        global $DB;
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->add_content($job);
        $jobid = $job->get('id');
        $this->assertTrue($DB->record_exists(target::TABLE, ['jobid' => $jobid]), 'Precondition: target must exist.');

        $run = executor::run($this->reload($job), run::ORIGIN_MANUAL);
        $this->assertTrue($DB->record_exists(change::TABLE, ['runid' => $run->get('id')]), 'Precondition: changes must exist.');

        $job = $this->reload($job);
        $job->archive();
        $job->delete();

        $this->assertFalse(job::record_exists($jobid));
        $this->assertFalse($DB->record_exists(target::TABLE, ['jobid' => $jobid]));
        $this->assertFalse($DB->record_exists(rule::TABLE, ['jobid' => $jobid]));
        $this->assertFalse($DB->record_exists(run::TABLE, ['jobid' => $jobid]));
        $this->assertFalse($DB->record_exists(change::TABLE, ['runid' => $run->get('id')]));
    }

    /**
     * has_targets_or_rules() is false for a new job and true once a target exists.
     */
    public function test_has_targets_or_rules(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $this->assertFalse($job->has_targets_or_rules());

        $category = $this->getDataGenerator()->create_category();
        target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        $this->assertTrue($job->has_targets_or_rules());
    }

    /**
     * can_activate() needs a target, a rule and an upcoming run, and is false for archived jobs.
     */
    public function test_can_activate(): void {
        $this->resetAfterTest();

        $job = $this->create_job();
        $this->assertFalse($job->can_activate());

        $job = $this->create_job();
        $this->add_content($job, true, false);
        $this->assertFalse($job->can_activate());

        $job = $this->create_job();
        $this->add_content($job, false, true);
        $this->assertFalse($job->can_activate());

        // Without schedule, and with only past run times, there is no upcoming run.
        $job = $this->create_job();
        $this->add_content($job, true, true, false);
        $this->assertFalse($job->can_activate());
        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        $job->set_runtimes([time() - DAYSECS]);
        $this->assertFalse($job->can_activate());

        $job = $this->create_job();
        $this->add_content($job);
        $this->assertTrue($job->can_activate());

        $job->archive();
        $this->assertFalse($this->reload($job)->can_activate());
    }

    /**
     * activate() switches a complete job on and rejects an incomplete one.
     */
    public function test_activate(): void {
        $this->resetAfterTest();

        $job = $this->create_job();
        $this->add_content($job);
        $job = $this->reload($job);
        $job->activate();
        $this->assertTrue((bool) $this->reload($job)->get('enabled'));

        $empty = $this->create_job();
        $this->expectException(\moodle_exception::class);
        $empty->activate();
    }

    /**
     * deactivate() switches an active job off directly in the database.
     */
    public function test_deactivate(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $job->set('enabled', 1);
        $job->update();

        $this->assertTrue((bool) $this->reload($job)->get('enabled'), 'Precondition: job must be active.');
        job::deactivate($job->get('id'));

        $this->assertFalse((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * archive() moves an active job to the archive and deactivates it.
     */
    public function test_archive(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->add_content($job);
        $job = $this->reload($job);
        $job->activate();
        $this->assertTrue((bool) $this->reload($job)->get('enabled'), 'Precondition: job must be active.');

        $job->archive();

        $job = $this->reload($job);
        $this->assertTrue((bool) $job->get('archived'));
        $this->assertFalse((bool) $job->get('enabled'));
    }

    /**
     * restore() brings an archived job back, but leaves it inactive.
     */
    public function test_restore(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $job->archive();
        $this->assertTrue((bool) $this->reload($job)->get('archived'), 'Precondition: job must be archived.');

        $job->restore();

        $job = $this->reload($job);
        $this->assertFalse((bool) $job->get('archived'));
        $this->assertFalse((bool) $job->get('enabled'));
    }

    /**
     * duplicate() creates an inactive copy with targets, rules, run times and recipients; the original stays as it is.
     */
    public function test_duplicate(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->add_content($job);
        $job->set_recipients([get_admin()->id]);
        $job->activate();

        $copy = $job->duplicate();

        $this->assertNotEquals($job->get('id'), $copy->get('id'));
        $this->assertSame(get_string('job_copyname', 'tool_capscheduler', 'Test job'), $copy->get('name'));
        $this->assertFalse((bool) $copy->get('enabled'));
        $this->assertNull($copy->get('lastrun'));
        $this->assertSame(1, target::count_records(['jobid' => $copy->get('id')]));
        $this->assertSame(1, rule::count_records(['jobid' => $copy->get('id')]));
        $this->assertSame($job->get_runtimes(), $copy->get_runtimes());
        $this->assertSame([(int) get_admin()->id], $copy->get_recipient_ids());
        $this->assertNotNull($copy->get('nextrun'));
        $this->assertTrue((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * calculate_nextrun() returns nothing without schedule and the earliest future time of a list.
     */
    public function test_calculate_nextrun(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();

        $job = $this->create_job();
        $this->assertNull($job->calculate_nextrun($now));

        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        foreach ([$now - DAYSECS, $now + 3 * DAYSECS, $now + DAYSECS] as $runtime) {
            $DB->insert_record('tool_capscheduler_schedule', (object) ['jobid' => $job->get('id'), 'runtime' => $runtime]);
        }
        $this->assertSame($now + DAYSECS, $job->calculate_nextrun($now));
        $this->assertNull($job->calculate_nextrun($now + 4 * DAYSECS));
    }

    /**
     * next_interval_run() starts on the start date and then follows the interval, up to the end date.
     */
    public function test_next_interval_run(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/Berlin');
        $start = $this->berlin('2026-03-23 00:00');
        $eight = 8 * HOURSECS;

        // Before the start: the first run on the start date.
        $this->assertSame(
            $this->berlin('2026-03-23 08:00'),
            job::next_interval_run($start, null, 7, $eight, $this->berlin('2026-03-20 12:00'))
        );

        // Exactly at a run time: the next run, never the same one.
        $this->assertSame(
            $this->berlin('2026-03-30 08:00'),
            job::next_interval_run($start, null, 7, $eight, $this->berlin('2026-03-23 08:00'))
        );

        // Between two runs.
        $this->assertSame(
            $this->berlin('2026-03-30 08:00'),
            job::next_interval_run($start, null, 7, $eight, $this->berlin('2026-03-24 10:00'))
        );

        // The end date includes its day; after it there is no run.
        $this->assertSame(
            $this->berlin('2026-03-30 08:00'),
            job::next_interval_run($start, $this->berlin('2026-03-30 00:00'), 7, $eight, $this->berlin('2026-03-24 10:00'))
        );
        $this->assertNull(
            job::next_interval_run($start, $this->berlin('2026-03-29 00:00'), 7, $eight, $this->berlin('2026-03-24 10:00'))
        );
    }

    /**
     * next_interval_run() keeps the local time when the clocks change (summer time on 29 March 2026 in Berlin).
     */
    public function test_next_interval_run_keeps_time_over_clock_change(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/Berlin');

        $run = job::next_interval_run(
            $this->berlin('2026-03-27 00:00'),
            null,
            1,
            8 * HOURSECS,
            $this->berlin('2026-03-28 09:00')
        );

        $this->assertSame($this->berlin('2026-03-29 08:00'), $run);
        $this->assertSame('08:00', (new \DateTime('@' . $run))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('H:i'));
    }

    /**
     * set_runtimes() stores a sorted list without duplicates and calculates the next run.
     */
    public function test_set_runtimes(): void {
        $this->resetAfterTest();
        $now = time();

        $job = $this->create_job();
        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        $job->set_runtimes([$now + 2 * DAYSECS, $now + DAYSECS, $now + DAYSECS, 0]);

        $this->assertSame([$now + DAYSECS, $now + 2 * DAYSECS], $job->get_runtimes());
        $this->assertEquals($now + DAYSECS, $this->reload($job)->get('nextrun'));

        $job->set_runtimes([]);
        $this->assertSame([], $job->get_runtimes());
        $this->assertNull($this->reload($job)->get('nextrun'));
    }

    /**
     * Changing the run times deactivates an active job, the same list again does not.
     */
    public function test_set_runtimes_deactivates_job(): void {
        $this->resetAfterTest();
        $runtime = time() + DAYSECS;

        $job = $this->create_job();
        $this->add_content($job);
        $job->set_runtimes([$runtime]);
        $job->activate();

        $job->set_runtimes([$runtime]);
        $this->assertTrue((bool) $this->reload($job)->get('enabled'));

        $job->set_runtimes([$runtime + DAYSECS]);
        $this->assertFalse((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * The run times of an archived job cannot be changed.
     */
    public function test_set_runtimes_archived(): void {
        $this->resetAfterTest();

        $job = $this->create_job();
        $job->set_runtimes([time() + DAYSECS]);
        $job->archive();

        $this->expectException(\moodle_exception::class);
        $job->set_runtimes([time() + 2 * DAYSECS]);
    }

    /**
     * set_recipients() stores a sorted list without duplicates; get_recipient_ids() returns it.
     */
    public function test_set_recipients(): void {
        $this->resetAfterTest();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        $job = $this->create_job();
        $this->assertSame([], $job->get_recipient_ids());

        $job->set_recipients([$user2->id, $user1->id, $user2->id, 0]);
        $this->assertSame([(int) $user1->id, (int) $user2->id], $job->get_recipient_ids());

        $job->set_recipients([]);
        $this->assertSame([], $job->get_recipient_ids());
    }

    /**
     * Changing the recipients deactivates an active job, the same list again does not.
     */
    public function test_set_recipients_deactivates_job(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $job = $this->create_job();
        $this->add_content($job);
        $job->set_recipients([$user->id]);
        $job->activate();

        $job->set_recipients([$user->id]);
        $this->assertTrue((bool) $this->reload($job)->get('enabled'));

        $job->set_recipients([]);
        $this->assertFalse((bool) $this->reload($job)->get('enabled'));
    }

    /**
     * The recipients of an archived job cannot be changed.
     */
    public function test_set_recipients_archived(): void {
        $this->resetAfterTest();

        $job = $this->create_job();
        $job->archive();

        $this->expectException(\moodle_exception::class);
        $job->set_recipients([get_admin()->id]);
    }

    /**
     * get_changed_fields() lists the changed fields, without the ignored ones, and compares values of any type.
     */
    public function test_get_changed_fields(): void {
        $old = (object) ['name' => 'Job', 'enabled' => '1', 'createreverse' => '0', 'maxdelay' => null];
        $new = (object) ['name' => 'Changed', 'enabled' => 0, 'createreverse' => false, 'maxdelay' => 600];

        $this->assertSame(['name', 'maxdelay'], job::get_changed_fields($old, $new));
        $this->assertSame(['name', 'enabled', 'maxdelay'], job::get_changed_fields($old, $new, []));
        $this->assertSame([], job::get_changed_fields($old, $old));
    }
}
