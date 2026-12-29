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

namespace tool_capscheduler\event;

use tool_capscheduler\local\executor;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job;
use tool_capscheduler\local\rule;
use tool_capscheduler\local\run;
use tool_capscheduler\local\target;

/**
 * Unit tests for the events of the plugin.
 *
 * First the event classes themselves, then the places in the persistents
 * that trigger them. Events triggered by pages (created, changed, schedule,
 * targets, rules, export) are only tested as classes.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(job_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(folder_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(run_completed::class)]
final class events_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a job with a target, a rule and a fixed run time, so it can be activated and run.
     *
     * @return job The inactive job.
     */
    private function create_job(): job {
        global $DB;

        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        $category = $this->getDataGenerator()->create_category();
        target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        $job = new job($job->get('id'));
        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        $job->set_runtimes([time() + DAYSECS]);
        return new job($job->get('id'));
    }

    /**
     * Get the events of a class from a sink.
     *
     * @param \phpunit_event_sink $sink The sink.
     * @param string $class Class of the events.
     * @return \core\event\base[] The events, in the order they were triggered.
     */
    private function get_events(\phpunit_event_sink $sink, string $class): array {
        return array_values(array_filter($sink->get_events(), fn($event): bool => $event instanceof $class));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Event classes.

    /**
     * Every event about a job has a name, a description with the job and a page, and is logged in the system context.
     */
    public function test_job_events(): void {
        $other = [
            job_duplicated::class => ['sourceid' => 5],
            job_deactivated::class => ['manual' => true],
            job_updated::class => ['fields' => ['name', 'description']],
            rules_updated::class => ['roleid' => 5, 'changed' => 2],
            targets_updated::class => ['added' => 2, 'deleted' => 1],
        ];
        $classes = [
            job_activated::class, job_archived::class, job_created::class, job_deactivated::class, job_deleted::class,
            job_duplicated::class, job_exported::class, job_imported::class, job_restored::class, job_updated::class,
            rules_updated::class, schedule_updated::class, targets_updated::class,
        ];
        $sink = $this->redirectEvents();
        foreach ($classes as $class) {
            $class::create_for_job(42, $other[$class] ?? [])->trigger();
        }
        $events = $sink->get_events();

        $this->assertCount(count($classes), $events);
        foreach ($events as $index => $event) {
            $this->assertInstanceOf($classes[$index], $event);
            $this->assertEquals(42, $event->objectid);
            $this->assertEquals(\context_system::instance(), $event->get_context());
            $this->assertNotEmpty($event::get_name());
            $this->assertStringContainsString("'42'", $event->get_description());
            $this->assertInstanceOf(\moodle_url::class, $event->get_url());
        }
    }

    /**
     * Events with required additional data refuse to be created without it.
     */
    public function test_job_events_validation(): void {
        $this->expectException(\coding_exception::class);
        job_duplicated::create_for_job(42)->trigger();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Triggered by the persistents.

    /**
     * Activating and deactivating by hand are logged; deactivating an inactive job is not.
     */
    public function test_activate_and_deactivate(): void {
        $job = $this->create_job();
        $sink = $this->redirectEvents();

        $job->activate();
        job::deactivate($job->get('id'), true);
        job::deactivate($job->get('id'), true);

        $this->assertCount(1, $this->get_events($sink, job_activated::class));
        $deactivated = $this->get_events($sink, job_deactivated::class);
        $this->assertCount(1, $deactivated);
        $this->assertTrue($deactivated[0]->other['manual']);
    }

    /**
     * A change of an active job deactivates it, which is logged, both for its settings and its content.
     */
    public function test_deactivated_by_change(): void {
        $job = $this->create_job();
        $job->activate();
        $sink = $this->redirectEvents();

        $job->set('name', 'Changed');
        $job->update();
        $this->assertEquals(0, (new job($job->get('id')))->get('enabled'));
        $job->activate();
        target::add_to_job($job->get('id'), [\context_coursecat::instance($this->getDataGenerator()->create_category()->id)->id]);

        $deactivated = $this->get_events($sink, job_deactivated::class);
        $this->assertCount(2, $deactivated);
        $this->assertFalse($deactivated[0]->other['manual']);
        $this->assertFalse($deactivated[1]->other['manual']);
    }

    /**
     * Archiving and restoring are logged, archiving without an extra deactivation.
     */
    public function test_archive_and_restore(): void {
        $job = $this->create_job();
        $job->activate();
        $sink = $this->redirectEvents();

        $job->archive();
        $job->restore();

        $this->assertCount(1, $this->get_events($sink, job_archived::class));
        $this->assertCount(1, $this->get_events($sink, job_restored::class));
        $this->assertCount(0, $this->get_events($sink, job_deactivated::class));
    }

    /**
     * Duplicating is logged with the copy as object and the original in sourceid.
     */
    public function test_duplicate(): void {
        $job = $this->create_job();
        $sink = $this->redirectEvents();

        $copy = $job->duplicate();

        $events = $this->get_events($sink, job_duplicated::class);
        $this->assertCount(1, $events);
        $this->assertEquals($copy->get('id'), $events[0]->objectid);
        $this->assertEquals($job->get('id'), $events[0]->other['sourceid']);
    }

    /**
     * Deleting is logged with the ID and a snapshot of the deleted job.
     */
    public function test_delete(): void {
        $job = $this->create_job();
        $job->archive();
        $jobid = $job->get('id');
        $sink = $this->redirectEvents();

        $job->delete();

        $events = $this->get_events($sink, job_deleted::class);
        $this->assertCount(1, $events);
        $this->assertEquals($jobid, $events[0]->objectid);
        $this->assertSame('Job', $events[0]->get_record_snapshot(job::TABLE, $jobid)->name);
    }

    /**
     * Finishing a run is logged with the job, the status and the origin.
     */
    public function test_run_completed(): void {
        $job = $this->create_job();
        $sink = $this->redirectEvents();

        $run = executor::run($job, run::ORIGIN_MANUAL);

        $events = $this->get_events($sink, run_completed::class);
        $this->assertCount(1, $events);
        $this->assertEquals($run->get('id'), $events[0]->objectid);
        $this->assertEquals($job->get('id'), $events[0]->other['jobid']);
        $this->assertEquals(run::STATUS_SUCCESS, $events[0]->other['status']);
        $this->assertEquals(run::ORIGIN_MANUAL, $events[0]->other['origin']);
        $this->assertStringContainsString('successful', $events[0]->get_description());
    }

    /**
     * Creating, changing and deleting a folder are logged.
     */
    public function test_folder_events(): void {
        $sink = $this->redirectEvents();

        $folder = new folder(0, (object) ['name' => 'Folder']);
        $folder->create();
        $folderid = $folder->get('id');
        $folder->set('name', 'Changed');
        $folder->update();
        $folder->delete();

        $events = $sink->get_events();
        $this->assertCount(3, $events);
        $this->assertInstanceOf(folder_created::class, $events[0]);
        $this->assertInstanceOf(folder_updated::class, $events[1]);
        $this->assertInstanceOf(folder_deleted::class, $events[2]);
        foreach ($events as $event) {
            $this->assertEquals($folderid, $event->objectid);
        }
    }
}
