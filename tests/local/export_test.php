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
 * Unit tests for the export of jobs.
 *
 * The tests follow the order of the methods in the class export. The
 * private methods are tested through job_data().
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(export::class)]
final class export_test extends \advanced_testcase {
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
     * Create a job on course categories: in a folder, with an interval, a category target and a rule.
     *
     * @return job The saved job.
     */
    private function create_interval_job(): job {
        global $DB;

        $folder = new folder(0, (object) ['name' => 'Semester']);
        $folder->create();
        $job = new job(0, (object) [
            'name' => 'Prohibit unenrol SoSe 26',
            'targetlevel' => CONTEXT_COURSECAT,
            'folderid' => $folder->get('id'),
            'scheduletype' => job::SCHEDULE_INTERVAL,
            'intervaldays' => 7,
            'intervaltime' => 8 * HOURSECS + 30 * MINSECS,
            'startdate' => $this->berlin('2026-03-23 00:00'),
            'enddate' => $this->berlin('2026-06-30 00:00'),
            'warnmode' => job::WARN_ON,
        ]);
        $job->create();

        $parent = $this->getDataGenerator()->create_category(['name' => 'SMSB', 'idnumber' => 'SMSB']);
        $category = $this->getDataGenerator()->create_category([
            'name' => 'Summer term 26',
            'idnumber' => 'SMSB-SoSe26',
            'parent' => $parent->id,
        ]);
        target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        return $job;
    }

    /**
     * Create a job on courses with fixed run times and a course target.
     *
     * @return job The saved job.
     */
    private function create_list_job(): job {
        $job = new job(0, (object) [
            'name' => 'Course job',
            'targetlevel' => CONTEXT_COURSE,
            'scheduletype' => job::SCHEDULE_LIST,
        ]);
        $job->create();
        $job->set_runtimes([$this->berlin('2026-04-01 06:00'), $this->berlin('2026-10-01 06:00')]);

        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Mathematics 1',
            'shortname' => 'MATH1',
            'idnumber' => 'M1',
        ]);
        target::add_to_job($job->get('id'), [\context_course::instance($course->id)->id]);
        return $job;
    }

    /**
     * build() describes the format and contains the existing jobs.
     */
    public function test_build(): void {
        global $CFG;

        $first = $this->create_interval_job();
        $second = $this->create_list_job();
        $data = export::build([$first->get('id'), $second->get('id'), -1]);

        $this->assertSame(export::FORMAT, $data['format']);
        $this->assertSame(export::VERSION, $data['version']);
        $this->assertSame('Europe/Berlin', $data['timezone']);
        $this->assertSame($CFG->wwwroot, $data['site']);
        $this->assertCount(2, $data['jobs']);
        $this->assertSame('Course job', $data['jobs'][1]['name']);
    }

    /**
     * to_json() gives the content of build() as JSON.
     */
    public function test_to_json(): void {
        $job = $this->create_interval_job();
        $json = export::to_json([$job->get('id')]);

        $data = json_decode($json, true);
        $this->assertSame(export::FORMAT, $data['format']);
        $this->assertEquals(export::build([$job->get('id')])['jobs'], $data['jobs']);
    }

    /**
     * filename() contains the name of a single job, otherwise "jobs".
     */
    public function test_filename(): void {
        $first = $this->create_interval_job();
        $second = $this->create_list_job();

        $this->assertMatchesRegularExpression(
            '/^capscheduler-prohibit-unenrol-sose-26-\d{8}-\d{4}\.json$/',
            export::filename([$first->get('id')])
        );
        $this->assertMatchesRegularExpression(
            '/^capscheduler-jobs-\d{8}-\d{4}\.json$/',
            export::filename([$first->get('id'), $second->get('id')])
        );
    }

    /**
     * job_data() describes a job with interval, folder, category target and rule.
     */
    public function test_job_data_interval(): void {
        $data = export::job_data($this->create_interval_job());

        $this->assertSame('Prohibit unenrol SoSe 26', $data['name']);
        $this->assertSame('Semester', $data['folder']['name']);
        $this->assertSame('coursecat', $data['targetlevel']);
        $this->assertSame('on', $data['warnmode']);
        $this->assertSame([
            'type' => 'interval',
            'intervaldays' => 7,
            'time' => '08:30',
            'startdate' => '2026-03-23',
            'enddate' => '2026-06-30',
        ], $data['schedule']);

        $this->assertCount(1, $data['targets']);
        $this->assertSame('coursecat', $data['targets'][0]['type']);
        $this->assertSame('SMSB-SoSe26', $data['targets'][0]['idnumber']);
        $this->assertSame([['name' => 'SMSB', 'idnumber' => 'SMSB']], $data['targets'][0]['path']);

        $this->assertSame([[
            'role' => 'student',
            'capability' => 'enrol/self:unenrolself',
            'permission' => 'prohibit',
        ]], $data['rules']);
    }

    /**
     * job_data() describes a job with fixed run times and a course target; missing targets are left out.
     */
    public function test_job_data_list(): void {
        $job = $this->create_list_job();
        $data = export::job_data($job);

        $this->assertNull($data['folder']);
        $this->assertSame('course', $data['targetlevel']);
        $this->assertSame(['type' => 'list', 'runtimes' => ['2026-04-01 06:00', '2026-10-01 06:00']], $data['schedule']);
        $this->assertSame('course', $data['targets'][0]['type']);
        $this->assertSame('MATH1', $data['targets'][0]['shortname']);

        // A target whose course was deleted is left out.
        delete_course($data['targets'][0]['id'], false);
        $this->assertSame([], export::job_data($job)['targets']);
    }
}
