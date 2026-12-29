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
 * Unit tests for the import of jobs.
 *
 * The tests follow the order of the methods in the class import. The
 * private methods are tested through analyse_job(). Most tests export a job
 * first and import the file again.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(import::class)]
final class import_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin in the timezone Europe/Berlin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/Berlin');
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
     * Create a job in a folder with fixed run times, a category target and a rule, and export it.
     *
     * The category has no ID number, so it can only be found by its path.
     *
     * @return array Content of the export file.
     */
    private function export_job(): array {
        global $DB;

        $folder = new folder(0, (object) ['name' => 'Semester']);
        $folder->create();
        $job = new job(0, (object) [
            'name' => 'Exported job',
            'targetlevel' => CONTEXT_COURSECAT,
            'folderid' => $folder->get('id'),
            'scheduletype' => job::SCHEDULE_LIST,
        ]);
        $job->create();
        $job->set_runtimes([$this->berlin('2026-04-01 06:00')]);

        $parent = $this->getDataGenerator()->create_category(['name' => 'Faculty']);
        $category = $this->getDataGenerator()->create_category(['name' => 'Summer term', 'parent' => $parent->id]);
        target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);

        return export::build([$job->get('id')]);
    }

    /**
     * parse() reads an export file and replaces an unknown timezone.
     */
    public function test_parse(): void {
        $data = $this->export_job();
        $this->assertSame($data, import::parse(json_encode($data)));

        $data['timezone'] = 'Nowhere/Unknown';
        $this->assertSame('Europe/Berlin', import::parse(json_encode($data))['timezone']);
    }

    /**
     * parse() rejects files of other formats, unknown versions and files without jobs.
     */
    public function test_parse_invalid(): void {
        $data = $this->export_job();
        $cases = [
            'no JSON' => ['{', 'import_error_format'],
            'other format' => [json_encode(['format' => 'other', 'jobs' => []]), 'import_error_format'],
            'newer version' => [json_encode(array_merge($data, ['version' => export::VERSION + 1])), 'import_error_version'],
            'no jobs' => [json_encode(array_merge($data, ['jobs' => []])), 'import_error_empty'],
        ];
        foreach ($cases as $case => [$json, $errorcode]) {
            try {
                import::parse($json);
                $this->fail('No exception for: ' . $case);
            } catch (\moodle_exception $exception) {
                $this->assertSame($errorcode, $exception->errorcode, $case);
            }
        }
    }

    /**
     * is_same_site() compares the address of the site.
     */
    public function test_is_same_site(): void {
        global $CFG;

        $this->assertTrue(import::is_same_site(['site' => $CFG->wwwroot]));
        $this->assertFalse(import::is_same_site(['site' => 'https://other.example.com']));
    }

    /**
     * analyse() finds the folder, targets and roles of an exported job again.
     */
    public function test_analyse(): void {
        $data = $this->export_job();
        [$analysis] = import::analyse($data);

        $this->assertSame('Exported job', $analysis->name);
        $this->assertSame([], $analysis->errors);
        $this->assertSame([get_string('import_warn_exists', 'tool_capscheduler')], $analysis->warnings);
        $this->assertSame('Semester', $analysis->folder['name']);
        $this->assertNotNull($analysis->folderid);
        $this->assertSame(job::SCHEDULE_LIST, $analysis->record->scheduletype);
        $this->assertSame([$this->berlin('2026-04-01 06:00')], $analysis->runtimes);
        $this->assertSame('Faculty / Summer term', $analysis->targets[0]->label);
        $this->assertNotNull($analysis->targets[0]->contextid);
        $this->assertNotNull($analysis->rules[0]->roleid);
        $this->assertSame(CAP_PROHIBIT, $analysis->rules[0]->permission);
    }

    /**
     * analyse_job() reports targets, roles and schedules it cannot use.
     */
    public function test_analyse_job_not_found(): void {
        $job = $this->export_job()['jobs'][0];
        $job['name'] = 'New job';
        $job['folder']['name'] = 'Other folder';
        $job['targets'][0]['path'][0]['name'] = 'Other faculty';
        $job['rules'][0]['role'] = 'unknownrole';
        $job['schedule'] = ['type' => 'list', 'runtimes' => ['1 April 2026']];

        $analysis = import::analyse_job($job, 'Europe/Berlin', false);

        $this->assertSame([], $analysis->errors);
        $this->assertNull($analysis->folderid);
        $this->assertNull($analysis->targets[0]->contextid);
        $this->assertNull($analysis->rules[0]->roleid);
        $this->assertSame(job::SCHEDULE_NONE, $analysis->record->scheduletype);
        $this->assertEqualsCanonicalizing([
            get_string('import_warn_schedule', 'tool_capscheduler'),
            get_string('import_warn_notarget', 'tool_capscheduler'),
        ], $analysis->warnings);
    }

    /**
     * analyse_job() reads an interval and rejects jobs without name and reverse jobs.
     */
    public function test_analyse_job_interval_and_errors(): void {
        $job = $this->export_job()['jobs'][0];
        $job['schedule'] = [
            'type' => 'interval',
            'intervaldays' => 7,
            'time' => '08:30',
            'startdate' => '2026-03-23',
            'enddate' => null,
        ];
        $record = import::analyse_job($job, 'Europe/Berlin', true)->record;
        $this->assertSame(job::SCHEDULE_INTERVAL, $record->scheduletype);
        $this->assertSame(8 * HOURSECS + 30 * MINSECS, $record->intervaltime);
        $this->assertSame($this->berlin('2026-03-23 00:00'), $record->startdate);
        $this->assertNull($record->enddate);

        $job['name'] = '';
        $job['reverseof'] = 'Original job';
        $this->assertEquals([
            get_string('import_error_name', 'tool_capscheduler'),
            get_string('import_error_reverse', 'tool_capscheduler'),
        ], import::analyse_job($job, 'Europe/Berlin', true)->errors);
    }

    /**
     * analyse_job() cleans names and patterns of a file edited by hand, so the job can be saved.
     */
    public function test_analyse_job_cleans_texts(): void {
        $job = $this->export_job()['jobs'][0];
        $job['name'] = "  <b>Bold</b>\n job " . str_repeat('x', 300);
        $job['folder'] = ['name' => ['not', 'a', 'text']];
        $job['patterns'] = [['field' => 'idnumber', 'pattern' => '<i>SMSB</i>-*']];
        $job['targets'][0]['path'] = 'not a list';

        $analysis = import::analyse_job($job, 'Europe/Berlin', true);

        $this->assertSame(255, \core_text::strlen($analysis->name));
        $this->assertStringStartsWith('Bold job xxx', $analysis->name);
        $this->assertNull($analysis->folder);
        $this->assertSame('SMSB-*', $analysis->patterns[0]->pattern);
        $this->assertCount(1, $analysis->targets);
    }

    /**
     * create_job() saves an inactive job with the targets, rules and run times that were found.
     */
    public function test_create_job(): void {
        [$analysis] = import::analyse($this->export_job());
        $job = import::create_job($analysis, $analysis->folderid);

        $this->assertSame('Exported job', $job->get('name'));
        $this->assertFalse((bool) $job->get('enabled'));
        $this->assertEquals($analysis->folderid, $job->get('folderid'));
        $this->assertSame(1, target::count_records(['jobid' => $job->get('id')]));
        $this->assertSame(1, rule::count_records(['jobid' => $job->get('id')]));
        $this->assertSame([$this->berlin('2026-04-01 06:00')], $job->get_runtimes());

        $analysis->errors[] = 'Error';
        $this->expectException(\coding_exception::class);
        import::create_job($analysis, null);
    }

    /**
     * create_folder() creates the folder of the file.
     */
    public function test_create_folder(): void {
        $folderid = import::create_folder(['name' => 'Imported', 'description' => 'From file', 'descriptionformat' => FORMAT_HTML]);

        $folder = new folder($folderid);
        $this->assertSame('Imported', $folder->get('name'));
        $this->assertSame('From file', $folder->get('description'));
    }
}
