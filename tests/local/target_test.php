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
 * Unit tests for the target persistent and its base class job_item.
 *
 * Covers the validation of job and context, the deactivation of the job on
 * every change (inherited from job_item) and the helpers get_context() and
 * add_to_job().
 *
 * The tests follow the order of the methods: define_properties(), then the
 * inherited validate_jobid(), validate_contextid(), the inherited hooks,
 * get_context() and add_to_job().
 *
 * Run with:
 * vendor/bin/phpunit --filter tool_capscheduler\\local\\target_test
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(target::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(job_item::class)]
final class target_test extends \advanced_testcase {
    /**
     * Create and save a job for the given target level.
     *
     * @param int $targetlevel CONTEXT_COURSECAT or CONTEXT_COURSE.
     * @return job The saved (inactive) job.
     */
    private function create_job(int $targetlevel = CONTEXT_COURSECAT): job {
        $job = new job(0, (object) ['name' => 'Test job', 'targetlevel' => $targetlevel]);
        return $job->create();
    }

    /**
     * Create a course category and return its context ID.
     *
     * @return int Context ID of the new category.
     */
    private function create_category_context(): int {
        $category = $this->getDataGenerator()->create_category();
        return \context_coursecat::instance($category->id)->id;
    }

    /**
     * Activate a job and make sure it really is active.
     *
     * @param job $job The job to activate.
     */
    private function activate(job $job): void {
        $job = job::get_record(['id' => $job->get('id')]);
        $job->set('enabled', 1);
        $job->update();
        $this->assertTrue($this->is_enabled($job), 'Precondition: job must be active.');
    }

    /**
     * Check whether a job is currently enabled in the database.
     *
     * @param job $job The job to check.
     * @return bool True if enabled.
     */
    private function is_enabled(job $job): bool {
        return (bool) job::get_record(['id' => $job->get('id')])->get('enabled');
    }

    /**
     * A category can be saved as target of a category job.
     */
    public function test_valid_target(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $target = new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $this->create_category_context()]);
        $target->create();

        $this->assertNotEmpty($target->get('id'));
    }

    /**
     * A target for a job that does not exist is rejected.
     */
    public function test_job_must_exist(): void {
        $this->resetAfterTest();

        $this->expectException(\core\invalid_persistent_exception::class);
        $target = new target(0, (object) ['jobid' => 999999, 'contextid' => $this->create_category_context()]);
        $target->create();
    }

    /**
     * Reverse jobs cannot have targets of their own.
     */
    public function test_reverse_job_has_no_targets(): void {
        $this->resetAfterTest();
        $original = $this->create_job();
        $reverse = new job(0, (object) [
            'name' => 'Reverse',
            'targetlevel' => CONTEXT_COURSECAT,
            'reverseofjobid' => $original->get('id'),
        ]);
        $reverse->create();

        $this->expectException(\core\invalid_persistent_exception::class);
        $target = new target(0, (object) ['jobid' => $reverse->get('id'), 'contextid' => $this->create_category_context()]);
        $target->create();
    }

    /**
     * Targets of an archived job can neither be added nor removed.
     */
    public function test_archived_job_is_read_only(): void {
        $this->resetAfterTest();
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        $first = $this->getDataGenerator()->create_category();
        $second = $this->getDataGenerator()->create_category();
        target::add_to_job($job->get('id'), [\context_coursecat::instance($first->id)->id]);
        $targetids = array_map(fn($target) => $target->get('id'), target::get_records(['jobid' => $job->get('id')]));

        $job = new job($job->get('id'));
        $job->archive();

        try {
            target::add_to_job($job->get('id'), [\context_coursecat::instance($second->id)->id]);
            $this->fail('Adding a target to an archived job must fail.');
        } catch (\core\invalid_persistent_exception $e) {
            // Expected: the validation rejects the archived job.
            $this->assertStringContainsString('jobid', $e->getMessage());
        }

        $this->expectException(\moodle_exception::class);
        target::delete_from_job($job->get('id'), $targetids);
    }

    /**
     * A context that does not exist is rejected.
     */
    public function test_context_must_exist(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $this->expectException(\core\invalid_persistent_exception::class);
        $target = new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => 999999]);
        $target->create();
    }

    /**
     * A course is rejected as target of a job for course categories.
     */
    public function test_context_must_match_target_level(): void {
        $this->resetAfterTest();
        $job = $this->create_job(CONTEXT_COURSECAT);
        $course = $this->getDataGenerator()->create_course();

        $this->expectException(\core\invalid_persistent_exception::class);
        $target = new target(0, (object) [
            'jobid' => $job->get('id'),
            'contextid' => \context_course::instance($course->id)->id,
        ]);
        $target->create();
    }

    /**
     * The same context can only be a target of a job once.
     */
    public function test_duplicate_target_not_allowed(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $contextid = $this->create_category_context();
        (new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $contextid]))->create();

        $this->expectException(\core\invalid_persistent_exception::class);
        (new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $contextid]))->create();
    }

    /**
     * Creating a target deactivates its job.
     */
    public function test_create_deactivates_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->activate($job);

        (new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $this->create_category_context()]))->create();

        $this->assertFalse($this->is_enabled($job));
    }

    /**
     * Updating a target deactivates its job.
     */
    public function test_update_deactivates_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $target = new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $this->create_category_context()]);
        $target->create();
        $this->activate($job);

        $target->set('contextid', $this->create_category_context());
        $target->update();

        $this->assertFalse($this->is_enabled($job));
    }

    /**
     * Deleting a target deactivates its job.
     */
    public function test_delete_deactivates_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $target = new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $this->create_category_context()]);
        $target->create();
        $this->activate($job);

        $target->delete();

        $this->assertFalse($this->is_enabled($job));
    }

    /**
     * get_context() returns the context, or null once the course was deleted.
     */
    public function test_get_context(): void {
        $this->resetAfterTest();
        $job = $this->create_job(CONTEXT_COURSE);
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $target = new target(0, (object) ['jobid' => $job->get('id'), 'contextid' => $coursecontext->id]);
        $target->create();

        $this->assertEquals($coursecontext->id, $target->get_context()->id);

        delete_course($course, false);
        $this->assertNull($target->get_context());
    }

    /**
     * get_display_name() shows the category path, or a notice once the course was deleted.
     */
    public function test_get_display_name(): void {
        $this->resetAfterTest();
        $parent = $this->getDataGenerator()->create_category(['name' => 'Faculty']);
        $child = $this->getDataGenerator()->create_category(['name' => 'Winter term', 'parent' => $parent->id]);
        $job = $this->create_job();
        $target = new target(0, (object) [
            'jobid' => $job->get('id'),
            'contextid' => \context_coursecat::instance($child->id)->id,
        ]);
        $target->create();

        $this->assertEquals('Faculty / Winter term', $target->get_display_name());

        $coursejob = $this->create_job(CONTEXT_COURSE);
        $course = $this->getDataGenerator()->create_course();
        $coursetarget = new target(0, (object) [
            'jobid' => $coursejob->get('id'),
            'contextid' => \context_course::instance($course->id)->id,
        ]);
        $coursetarget->create();
        delete_course($course, false);

        $this->assertEquals(
            get_string('target_missing', 'tool_capscheduler', $coursetarget->get('contextid')),
            $coursetarget->get_display_name()
        );
    }

    /**
     * get_idnumber_path() shows the ID numbers from the top down to the target.
     */
    public function test_get_idnumber_path(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $faculty = $generator->create_category(['idnumber' => 'FAK']);
        $term = $generator->create_category(['parent' => $faculty->id, 'idnumber' => 'SMSB-SoSe26']);
        $noid = $generator->create_category(['parent' => $term->id]);
        $course = $generator->create_course(['category' => $noid->id, 'idnumber' => 'WPM-01']);
        $plain = $generator->create_category();

        $categoryjob = new job(0, (object) ['name' => 'Categories', 'targetlevel' => CONTEXT_COURSECAT]);
        $categoryjob->create();
        $coursejob = new job(0, (object) ['name' => 'Courses', 'targetlevel' => CONTEXT_COURSE]);
        $coursejob->create();

        $termtarget = new target(0, (object) [
            'jobid' => $categoryjob->get('id'),
            'contextid' => \context_coursecat::instance($term->id)->id,
        ]);
        $this->assertSame('FAK / SMSB-SoSe26', $termtarget->get_idnumber_path());

        $coursetarget = new target(0, (object) [
            'jobid' => $coursejob->get('id'),
            'contextid' => \context_course::instance($course->id)->id,
        ]);
        $this->assertSame('FAK / SMSB-SoSe26 / – / WPM-01', $coursetarget->get_idnumber_path());

        $plaintarget = new target(0, (object) [
            'jobid' => $categoryjob->get('id'),
            'contextid' => \context_coursecat::instance($plain->id)->id,
        ]);
        $this->assertSame('', $plaintarget->get_idnumber_path());
    }

    /**
     * add_to_job() adds several contexts at once and skips contexts the job already has.
     */
    public function test_add_to_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $first = $this->create_category_context();
        $second = $this->create_category_context();

        $this->assertEquals(2, target::add_to_job($job->get('id'), [$first, $second]));
        $this->assertEquals(1, target::add_to_job($job->get('id'), [$first, $this->create_category_context()]));
        $this->assertEquals(3, target::count_records(['jobid' => $job->get('id')]));
    }

    /**
     * add_to_job() saves nothing if one of the contexts is invalid.
     */
    public function test_add_to_job_is_all_or_nothing(): void {
        $this->resetAfterTest();
        // The rollback must really reach the database; on PostgreSQL the test itself runs in a transaction.
        $this->preventResetByRollback();
        $job = $this->create_job();

        try {
            target::add_to_job($job->get('id'), [$this->create_category_context(), 999999]);
            $this->fail('An exception was expected.');
        } catch (\core\invalid_persistent_exception $e) {
            $this->assertEquals(0, target::count_records(['jobid' => $job->get('id')]));
        }
    }

    /**
     * delete_from_job() removes the selected targets and ignores targets of other jobs.
     */
    public function test_delete_from_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $otherjob = $this->create_job();
        target::add_to_job($job->get('id'), [
            $this->create_category_context(),
            $this->create_category_context(),
            $this->create_category_context(),
        ]);
        target::add_to_job($otherjob->get('id'), [$this->create_category_context()]);
        $targets = array_values(target::get_records(['jobid' => $job->get('id')]));
        $othertargets = array_values(target::get_records(['jobid' => $otherjob->get('id')]));

        $deleted = target::delete_from_job($job->get('id'), [
            $targets[0]->get('id'),
            $targets[1]->get('id'),
            $othertargets[0]->get('id'),
        ]);

        $this->assertEquals(2, $deleted);
        $this->assertEquals(1, target::count_records(['jobid' => $job->get('id')]));
        $this->assertEquals(1, target::count_records(['jobid' => $otherjob->get('id')]));
    }

    /**
     * search() finds course categories by name, ID number and ID and leaves out existing targets.
     */
    public function test_search(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $wpm = $generator->create_category(['name' => 'Wahlpflichtmodule', 'idnumber' => 'SMSB-SoSe26-WPM']);
        $other = $generator->create_category(['name' => 'Other', 'idnumber' => 'XYZ']);
        $wpmcontextid = \context_coursecat::instance($wpm->id)->id;
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();

        // Part of the ID number, upper and lower case does not matter.
        $result = target::search($job->get('id'), 'wpm');
        $this->assertSame([$wpmcontextid], array_column($result['targets'], 'contextid'));
        $this->assertSame('SMSB-SoSe26-WPM', $result['targets'][0]->idnumberpath);
        $this->assertFalse($result['overflow']);

        // Part of the name.
        $result = target::search($job->get('id'), 'pflicht');
        $this->assertSame([$wpmcontextid], array_column($result['targets'], 'contextid'));

        // ID.
        $result = target::search($job->get('id'), (string) $other->id);
        $this->assertContains(\context_coursecat::instance($other->id)->id, array_column($result['targets'], 'contextid'));

        // Existing targets are left out, an empty search finds nothing.
        target::add_to_job($job->get('id'), [$wpmcontextid]);
        $this->assertSame([], target::search($job->get('id'), 'wpm')['targets']);
        $this->assertSame([], target::search($job->get('id'), '  ')['targets']);
    }

    /**
     * search() finds courses by short name, ID number and ID, but never the front page.
     */
    public function test_search_courses(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Mathematik',
            'shortname' => 'MA1',
            'idnumber' => 'WPM-01',
        ]);
        $coursecontextid = \context_course::instance($course->id)->id;
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSE]);
        $job->create();

        $this->assertSame([$coursecontextid], array_column(target::search($job->get('id'), 'wpm-01')['targets'], 'contextid'));
        $this->assertContains($coursecontextid, array_column(target::search($job->get('id'), 'ma1')['targets'], 'contextid'));
        $this->assertContains(
            $coursecontextid,
            array_column(target::search($job->get('id'), (string) $course->id)['targets'], 'contextid')
        );

        $sitecontextid = \context_course::instance(SITEID)->id;
        $siteresults = target::search($job->get('id'), (string) SITEID)['targets'];
        $this->assertNotContains($sitecontextid, array_column($siteresults, 'contextid'));
    }

    /**
     * search() returns at most $limit results and tells whether there are more.
     */
    public function test_search_overflow(): void {
        $this->resetAfterTest();
        foreach (['A', 'B', 'C'] as $letter) {
            $this->getDataGenerator()->create_category(['name' => 'Term ' . $letter]);
        }
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();

        $result = target::search($job->get('id'), 'term', 2);

        $this->assertCount(2, $result['targets']);
        $this->assertTrue($result['overflow']);
    }
}
