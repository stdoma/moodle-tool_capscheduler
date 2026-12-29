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

namespace tool_capscheduler;

use tool_capscheduler\local\job;
use tool_capscheduler\local\pattern;
use tool_capscheduler\local\target;

/**
 * Unit tests for the data generator of the capability scheduler.
 *
 * The tests follow the order of the methods in the generator.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler_generator::class)]
final class generator_test extends \advanced_testcase {
    /** @var \tool_capscheduler_generator The generator. */
    private \tool_capscheduler_generator $generator;

    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_capscheduler');
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Folders and jobs.

    /**
     * Folders get a default name.
     */
    public function test_create_folder(): void {
        $this->assertSame('Folder 1', $this->generator->create_folder()->get('name'));
        $this->assertSame('Mine', $this->generator->create_folder(['name' => 'Mine'])->get('name'));
    }

    /**
     * Jobs get defaults, words are converted, and run times make a job with fixed run times.
     */
    public function test_create_job(): void {
        $folder = $this->generator->create_folder();
        $job = $this->generator->create_job(['folderid' => $folder->get('id'), 'targetlevel' => 'course']);
        $this->assertSame('Job 1', $job->get('name'));
        $this->assertEquals(CONTEXT_COURSE, $job->get('targetlevel'));
        $this->assertEquals(job::SCHEDULE_NONE, $job->get('scheduletype'));
        $this->assertEquals($folder->get('id'), $job->get('folderid'));
        $this->assertEquals(0, $job->get('enabled'));

        $runtime = time() + DAYSECS;
        $job = $this->generator->create_job(['name' => 'Listed', 'runtimes' => (string) $runtime]);
        $this->assertEquals(job::SCHEDULE_LIST, $job->get('scheduletype'));
        $this->assertSame([$runtime], $job->get_runtimes());
        $this->assertEquals($runtime, $job->get('nextrun'));
    }

    /**
     * A job is activated after its targets and rules.
     */
    public function test_create_job_activation(): void {
        $job = $this->generator->create_job();
        $category = $this->getDataGenerator()->create_category();
        $this->generator->create_target(['jobid' => $job->get('id'), 'categoryid' => $category->id]);

        $job = $this->generator->create_job_activation(['jobid' => $job->get('id')]);

        $this->assertEquals(1, $job->get('enabled'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Content of jobs.

    /**
     * Targets can be given as category, course or context; the job must have the matching target level.
     */
    public function test_create_target(): void {
        $categoryjob = $this->generator->create_job();
        $coursejob = $this->generator->create_job(['targetlevel' => 'course']);
        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);

        $target = $this->generator->create_target(['jobid' => $categoryjob->get('id'), 'categoryid' => $category->id]);
        $this->assertEquals(\context_coursecat::instance($category->id)->id, $target->get('contextid'));
        $target = $this->generator->create_target(['jobid' => $categoryjob->get('id'), 'contextid' => $context->id]);
        $this->assertEquals($context->id, $target->get('contextid'));
        $target = $this->generator->create_target(['jobid' => $coursejob->get('id'), 'courseid' => $course->id]);
        $this->assertEquals(\context_course::instance($course->id)->id, $target->get('contextid'));
        $this->assertSame(2, target::count_records(['jobid' => $categoryjob->get('id')]));
        $this->assertSame(1, target::count_records(['jobid' => $coursejob->get('id')]));
    }

    /**
     * Patterns compare with the ID number by default.
     */
    public function test_create_pattern(): void {
        $job = $this->generator->create_job();

        $pattern = $this->generator->create_pattern(['jobid' => $job->get('id'), 'pattern' => 'SMSB-*']);

        $this->assertSame(pattern::FIELD_IDNUMBER, $pattern->get('field'));
        $this->assertSame('SMSB-*', $pattern->get('pattern'));
    }

    /**
     * The permission of a rule can be given as word.
     */
    public function test_create_rule(): void {
        global $DB;

        $job = $this->generator->create_job();
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);

        $rule = $this->generator->create_rule([
            'jobid' => $job->get('id'),
            'roleid' => $roleid,
            'capability' => 'enrol/self:unenrolself',
            'permission' => 'prohibit',
        ]);

        $this->assertEquals(CAP_PROHIBIT, $rule->get('permission'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Holidays.

    /**
     * Holidays are considered by default.
     */
    public function test_create_holiday(): void {
        $holiday = $this->generator->create_holiday(['day' => '20271225', 'name' => 'Christmas']);

        $this->assertSame(20271225, (int) $holiday->get('day'));
        $this->assertEquals(1, $holiday->get('enabled'));
    }
}
