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
 * Unit tests for patterns as targets of a job.
 *
 * First the methods of the class pattern, in their order, then how other
 * classes handle patterns: target, precheck, executor, job, export and import.
 *
 * The course categories have ID numbers like at a university with a course
 * category per semester: SMSB-WiSe26 with its subcategory SMSB-WiSe26-WPM,
 * WiSe26-INF (semester at the start) and SMSB-SoSe26.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(pattern::class)]
final class pattern_test extends \advanced_testcase {
    /** @var string Capability changed by the rules of the tests. */
    private const CAPABILITY = 'enrol/self:unenrolself';

    /** @var \context_coursecat[] Contexts of the course categories, keyed by ID number. */
    private array $categories = [];

    /**
     * Reset the database after each test, log in as admin and create the course categories.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $winter = $generator->create_category(['name' => 'Winter term 26', 'idnumber' => 'SMSB-WiSe26']);
        $categories = [
            $winter,
            $generator->create_category(['name' => 'Electives', 'idnumber' => 'SMSB-WiSe26-WPM', 'parent' => $winter->id]),
            $generator->create_category(['name' => 'Computer science', 'idnumber' => 'WiSe26-INF']),
            $generator->create_category(['name' => 'Summer term 26', 'idnumber' => 'SMSB-SoSe26']),
            // Same name as a semester, but no ID number: never found.
            $generator->create_category(['name' => 'SMSB-WiSe26 information']),
        ];
        foreach ($categories as $category) {
            $this->categories[$category->idnumber ?: $category->name] = \context_coursecat::instance($category->id);
        }
    }

    /**
     * Get the ID of the role student.
     *
     * @return int ID of the role.
     */
    private function get_student_roleid(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    }

    /**
     * Create a job with patterns and a rule that prohibits the capability for students.
     *
     * @param string[] $patterns Patterns, compared with the ID number.
     * @param int $targetlevel Target level of the job.
     * @return job The job.
     */
    private function create_job(array $patterns, int $targetlevel = CONTEXT_COURSECAT): job {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => $targetlevel]);
        $job->create();
        foreach ($patterns as $text) {
            $this->create_pattern($job, $text);
        }
        rule::save_for_role($job->get('id'), $this->get_student_roleid(), [self::CAPABILITY => CAP_PROHIBIT]);
        return new job($job->get('id'));
    }

    /**
     * Create a pattern of a job.
     *
     * @param job $job The job.
     * @param string $text The pattern.
     * @param string $field Field the pattern is compared with.
     * @return pattern The saved pattern.
     */
    private function create_pattern(job $job, string $text, string $field = pattern::FIELD_IDNUMBER): pattern {
        $pattern = new pattern(0, (object) ['jobid' => $job->get('id'), 'field' => $field, 'pattern' => $text]);
        return $pattern->create();
    }

    /**
     * Get the ID numbers of the course categories a pattern finds.
     *
     * @param job $job The job of the pattern.
     * @param string $text The pattern.
     * @return string[] ID numbers, sorted.
     */
    private function find(job $job, string $text): array {
        $pattern = new pattern(0, (object) ['jobid' => $job->get('id'), 'pattern' => $text]);
        $idnumbers = array_values(array_intersect_key(
            array_flip(array_map(fn(\context $context): int => (int) $context->id, $this->categories)),
            $pattern->get_targets()
        ));
        sort($idnumbers);
        return $idnumbers;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Class pattern.

    /**
     * Course categories can only be compared by their ID number.
     */
    public function test_validate_field(): void {
        $job = $this->create_job([]);
        $pattern = new pattern(0, (object) [
            'jobid' => $job->get('id'),
            'field' => pattern::FIELD_SHORTNAME,
            'pattern' => 'SMSB*',
        ]);
        $this->assertArrayHasKey('field', $pattern->validate());

        $coursejob = $this->create_job([], CONTEXT_COURSE);
        $this->assertTrue($this->create_pattern($coursejob, 'SMSB*', pattern::FIELD_SHORTNAME)->is_valid());
    }

    /**
     * A pattern needs more than placeholders and must not be in the job twice.
     */
    public function test_validate_pattern(): void {
        $job = $this->create_job(['SMSB-WiSe26*']);
        foreach (['*', '*?*', '   ', 'SMSB-WiSe26*'] as $text) {
            $pattern = new pattern(0, (object) ['jobid' => $job->get('id'), 'pattern' => $text]);
            $this->assertArrayHasKey('pattern', $pattern->validate(), $text);
        }
    }

    /**
     * Spaces around the pattern are removed.
     */
    public function test_before_validate(): void {
        $pattern = $this->create_pattern($this->create_job([]), '  SMSB*  ');
        $this->assertSame('SMSB*', $pattern->get('pattern'));
    }

    /**
     * Courses offer the short name in addition.
     */
    public function test_get_field_options(): void {
        $this->assertSame([pattern::FIELD_IDNUMBER], array_keys(pattern::get_field_options(CONTEXT_COURSECAT)));
        $this->assertSame(
            [pattern::FIELD_IDNUMBER, pattern::FIELD_SHORTNAME],
            array_keys(pattern::get_field_options(CONTEXT_COURSE))
        );
    }

    /**
     * The label names the pattern and the field.
     */
    public function test_get_label(): void {
        $pattern = $this->create_pattern($this->create_job([]), 'SMSB*');
        $this->assertSame('SMSB* (' . get_string('pattern_field_idnumber', 'tool_capscheduler') . ')', $pattern->get_label());
    }

    /**
     * * and ? become % and _, while % and _ of the pattern are found as they are.
     */
    public function test_to_like(): void {
        global $DB;
        $this->assertSame('SMSB-%', pattern::to_like('SMSB-*'));
        $this->assertSame('SMSB_26', pattern::to_like('SMSB?26'));
        $this->assertSame($DB->sql_like_escape('A%B_C'), pattern::to_like('A%B_C'));
    }

    /**
     * Only patterns of the given job are removed.
     */
    public function test_delete_from_job(): void {
        $job = $this->create_job(['SMSB*', 'WiSe*']);
        $other = $this->create_job(['SMSB*']);
        $getids = fn(job $owner): array => array_map(
            fn(pattern $pattern): int => (int) $pattern->get('id'),
            pattern::get_records(['jobid' => $owner->get('id')])
        );
        $ids = $getids($job);
        $otherids = $getids($other);

        $this->assertSame(0, pattern::delete_from_job($job->get('id'), []));
        $this->assertSame(2, pattern::delete_from_job($job->get('id'), array_merge($ids, $otherids)));
        $this->assertSame(0, pattern::count_records(['jobid' => $job->get('id')]));
        $this->assertSame(1, pattern::count_records(['jobid' => $other->get('id')]));
    }

    /**
     * The placeholders work at the start, in the middle and at the end; upper and lower case does not matter.
     */
    public function test_get_targets(): void {
        $job = $this->create_job([]);

        $this->assertSame(['SMSB-WiSe26', 'SMSB-WiSe26-WPM'], $this->find($job, 'SMSB-WiSe26*'));
        $this->assertSame(['SMSB-WiSe26-WPM'], $this->find($job, '*-WiSe26-*'));
        $this->assertSame(['SMSB-WiSe26', 'SMSB-WiSe26-WPM', 'WiSe26-INF'], $this->find($job, '*WiSe26*'));
        $this->assertSame(['WiSe26-INF'], $this->find($job, 'wise26-*'));
        $this->assertSame(['SMSB-SoSe26', 'SMSB-WiSe26'], $this->find($job, 'SMSB-??Se26'));
        $this->assertSame([], $this->find($job, 'SMSB-WiSe2'));
    }

    /**
     * Courses are found by ID number or short name, never the front page.
     */
    public function test_get_targets_courses(): void {
        $generator = $this->getDataGenerator();
        $byidnumber = $generator->create_course(['shortname' => 'MA1', 'idnumber' => 'SMSB-WiSe26-MA1']);
        $byshortname = $generator->create_course(['shortname' => 'SMSB-WiSe26-PH1', 'idnumber' => '']);
        $job = $this->create_job([], CONTEXT_COURSE);

        $pattern = $this->create_pattern($job, 'SMSB-WiSe26-*');
        $this->assertEquals([\context_course::instance($byidnumber->id)->id], array_keys($pattern->get_targets()));

        $pattern = $this->create_pattern($job, 'SMSB-WiSe26-*', pattern::FIELD_SHORTNAME);
        $this->assertEquals([\context_course::instance($byshortname->id)->id], array_keys($pattern->get_targets()));

        // A pattern that matches every short name cannot be saved, but even then the front page would not be found.
        $pattern = new pattern(0, (object) ['jobid' => $job->get('id'), 'field' => pattern::FIELD_SHORTNAME, 'pattern' => '*?']);
        $this->assertArrayNotHasKey(\context_course::instance(SITEID)->id, $pattern->get_targets());
    }

    /**
     * The names of what was found are sorted.
     */
    public function test_get_target_names(): void {
        $pattern = $this->create_pattern($this->create_job([]), 'SMSB-*');
        $names = $pattern->get_target_names();
        $this->assertCount(3, $names);
        $sorted = $names;
        \core_collator::asort($sorted);
        $this->assertSame(array_values($sorted), $names);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Patterns in other classes.

    /**
     * The targets of a job are its own targets and what its patterns find, every context only once.
     */
    public function test_target_get_for_job(): void {
        $job = $this->create_job(['SMSB-WiSe26*', '*WiSe26']);
        target::add_to_job($job->get('id'), [$this->categories['SMSB-SoSe26']->id, $this->categories['SMSB-WiSe26']->id]);

        $targets = target::get_for_job($job->get('id'));

        $this->assertEquals([
            $this->categories['SMSB-SoSe26']->id,
            $this->categories['SMSB-WiSe26']->id,
            $this->categories['SMSB-WiSe26-WPM']->id,
        ], array_keys($targets));
        $this->assertNotEmpty($targets[$this->categories['SMSB-WiSe26']->id]->get('id'));
        $this->assertSame(0, (int) $targets[$this->categories['SMSB-WiSe26-WPM']->id]->get('id'));
    }

    /**
     * The precheck lists what the patterns find and notes targets below other targets.
     */
    public function test_precheck(): void {
        $job = $this->create_job(['SMSB-WiSe26*', 'XYZ*']);

        $precheck = new precheck($job);

        $patterns = $precheck->get_patterns();
        $this->assertCount(2, $patterns);
        $this->assertCount(2, $patterns[0]->names);
        $this->assertSame([], $patterns[1]->names);
        $this->assertFalse($precheck->has_errors());
        $inherited = array_filter($precheck->get_items(), fn(\stdClass $item): bool => (bool) $item->messages);
        $this->assertCount(1, $inherited);
        $this->assertEquals($this->categories['SMSB-WiSe26-WPM']->id, reset($inherited)->contextid);
    }

    /**
     * A job whose patterns find nothing cannot run.
     */
    public function test_precheck_nothing_found(): void {
        $precheck = new precheck($this->create_job(['XYZ*']));

        $this->assertTrue($precheck->has_errors());
        $this->assertSame([get_string('precheck_patternsnomatch', 'tool_capscheduler')], $precheck->get_job_errors());
    }

    /**
     * A run sets the permission on what the patterns find, also on course categories created later.
     */
    public function test_executor(): void {
        global $DB;
        $job = $this->create_job(['SMSB-WiSe26*']);
        $later = \context_coursecat::instance(
            $this->getDataGenerator()->create_category(['idnumber' => 'SMSB-WiSe26-NEU'])->id
        );

        $run = executor::run($job, run::ORIGIN_MANUAL);

        $this->assertEquals(run::STATUS_SUCCESS, $run->get('status'));
        $this->assertSame(3, (new run($run->get('id')))->get_counts()[change::RESULT_CHANGED]);
        foreach ([$this->categories['SMSB-WiSe26'], $later] as $context) {
            $this->assertEquals(CAP_PROHIBIT, $DB->get_field('role_capabilities', 'permission', [
                'contextid' => $context->id,
                'roleid' => $this->get_student_roleid(),
                'capability' => self::CAPABILITY,
            ]));
        }
        $this->assertFalse($DB->record_exists('role_capabilities', ['contextid' => $this->categories['SMSB-SoSe26']->id]));
    }

    /**
     * A job with a pattern can be activated and duplicated; its patterns are deleted with it.
     */
    public function test_job(): void {
        $job = $this->create_job(['SMSB-WiSe26*']);
        $this->assertTrue($job->has_targets_or_rules());
        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        $job->set_runtimes([time() + DAYSECS]);
        $this->assertTrue((new job($job->get('id')))->can_activate());

        $copy = $job->duplicate();
        $this->assertSame(1, pattern::count_records(['jobid' => $copy->get('id')]));

        $job = new job($job->get('id'));
        $job->archive();
        $job->delete();
        $this->assertSame(0, pattern::count_records(['jobid' => $job->get('id')]));
    }

    /**
     * Patterns are exported as they are and imported again; unusable patterns are only listed.
     */
    public function test_export_import(): void {
        $job = $this->create_job(['SMSB-WiSe26*']);

        $data = export::build([$job->get('id')])['jobs'][0];
        $this->assertSame([['field' => pattern::FIELD_IDNUMBER, 'pattern' => 'SMSB-WiSe26*']], $data['patterns']);

        $data['targets'] = [];
        $data['patterns'][] = ['field' => pattern::FIELD_SHORTNAME, 'pattern' => 'SMSB*'];
        $analysis = import::analyse_job($data, 'Europe/Berlin', true);
        $this->assertSame([pattern::FIELD_IDNUMBER, null], array_column($analysis->patterns, 'field'));
        $this->assertNotContains(get_string('import_warn_notarget', 'tool_capscheduler'), $analysis->warnings);

        $imported = import::create_job($analysis, null);
        $this->assertSame(1, pattern::count_records(['jobid' => $imported->get('id')]));
    }
}
