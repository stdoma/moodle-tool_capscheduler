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
 * Unit tests for the output of the command line script.
 *
 * The tests follow the order of the methods in the class cli.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cli::class)]
final class cli_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Create a job with a course category as target and a rule for the role student.
     *
     * @param string $name Name of the job.
     * @param array $fields Further fields of the job, e.g. folderid.
     * @return job The job, as stored.
     */
    private function create_job(string $name, array $fields = []): job {
        global $DB;

        $defaults = ['name' => $name, 'targetlevel' => CONTEXT_COURSECAT, 'scheduletype' => job::SCHEDULE_LIST];
        $job = new job(0, (object) array_merge($defaults, $fields));
        $job->create();
        $context = \context_coursecat::instance($this->getDataGenerator()->create_category(['name' => 'Cat ' . $name])->id);
        target::add_to_job($job->get('id'), [$context->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        return new job($job->get('id'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Job list.

    /**
     * Without jobs, the list is a note.
     */
    public function test_get_job_list_empty(): void {
        $this->assertSame(get_string('cli_nojobs', 'tool_capscheduler'), cli::get_job_list());
    }

    /**
     * The list has a row per job that is not archived, ordered by name, with status and folder.
     */
    public function test_get_job_list(): void {
        global $DB;

        $folder = (new folder(0, (object) ['name' => 'Semester']))->create();
        $bravo = $this->create_job('Bravo', ['folderid' => $folder->get('id')]);
        $alpha = $this->create_job('Alpha');
        $archived = $this->create_job('Archived');
        $DB->set_field(job::TABLE, 'archived', 1, ['id' => $archived->get('id')]);

        $lines = explode("\n", cli::get_job_list());

        // Heading, dashes and one row per job.
        $this->assertCount(4, $lines);
        $this->assertStringStartsWith('ID', $lines[0]);
        $this->assertMatchesRegularExpression('/^-+  -+/', $lines[1]);
        $this->assertStringStartsWith((string) $alpha->get('id'), $lines[2]);
        $this->assertStringContainsString('Alpha', $lines[2]);
        $this->assertStringContainsString(get_string('job_status_inactive', 'tool_capscheduler'), $lines[2]);
        $this->assertStringStartsWith((string) $bravo->get('id'), $lines[3]);
        $this->assertStringEndsWith('Semester', $lines[3]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Precheck.

    /**
     * Errors of the job as a whole are listed and counted as errors.
     */
    public function test_get_precheck_report_job_errors(): void {
        $job = (new job(0, (object) ['name' => 'Empty', 'targetlevel' => CONTEXT_COURSECAT]))->create();

        $report = cli::get_precheck_report(new precheck($job), false);

        $title = get_string('precheck_title', 'tool_capscheduler', 'Empty (ID ' . $job->get('id') . ')');
        $this->assertStringStartsWith($title, $report);
        $this->assertStringContainsString(get_string('precheck_filter_error', 'tool_capscheduler') . ': 2', $report);
        $error = '[' . get_string('precheck_status_error', 'tool_capscheduler') . '] ';
        $this->assertStringContainsString($error . get_string('precheck_notargets', 'tool_capscheduler'), $report);
        $this->assertStringContainsString($error . get_string('precheck_norules', 'tool_capscheduler'), $report);
    }

    /**
     * Combinations without problems are only listed with $all.
     */
    public function test_get_precheck_report_all(): void {
        $precheck = new precheck($this->create_job('Job'));
        $this->assertFalse($precheck->has_errors());
        $this->assertFalse($precheck->has_warnings());

        $report = cli::get_precheck_report($precheck, false);
        $this->assertStringNotContainsString('enrol/self:unenrolself', $report);

        $report = cli::get_precheck_report($precheck, true);
        $this->assertStringContainsString('Cat Job', $report);
        $this->assertStringContainsString(
            'enrol/self:unenrolself | ' . get_string('inherit', 'role') . ' -> ' . get_string('prohibit', 'role'),
            $report
        );
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * The columns of a table are as wide as their longest value, separated by two spaces, without spaces at the end.
     */
    public function test_format_table(): void {
        $table = cli::format_table(['ID', 'Name'], [[1, 'Ä long name'], [12, 'B']]);

        $this->assertSame(implode("\n", [
            'ID  Name',
            '--  -----------',
            '1   Ä long name',
            '12  B',
        ]), $table);
    }

    /**
     * HTML is converted to plain text in one line.
     */
    public function test_text(): void {
        $this->assertSame('A & B "C"', cli::text('A &amp; B &quot;C&quot;'));
        $this->assertSame('One two', cli::text("<p>One</p>\n<p>two</p>"));
    }
}
