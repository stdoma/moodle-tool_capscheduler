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

namespace tool_capscheduler\reportbuilder\local\systemreports;

use context_system;
use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\system_report_factory;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job;
use tool_capscheduler\local\rule;
use tool_capscheduler\local\target;

/**
 * Unit tests for the job list (system report and job entity).
 *
 * The report is rendered as HTML and the tests check what it contains:
 * which jobs appear in which tab, the content of the columns and the
 * offered actions.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\reportbuilder\local\entities\job::class)]
final class jobs_test extends \advanced_testcase {
    /**
     * Reset the database after each test and log in as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Render the job list as HTML.
     *
     * @param bool $archived True for the archive tab.
     * @return string HTML of the report.
     */
    private function render_report(bool $archived = false): string {
        global $PAGE;

        $PAGE->set_url(new \moodle_url('/admin/tool/capscheduler/index.php'));
        $report = system_report_factory::create(
            jobs::class,
            context_system::instance(),
            'tool_capscheduler',
            $archived ? 'archive' : 'jobs',
            0,
            ['archived' => (int) $archived]
        );
        return $report->output();
    }

    /**
     * Create and save a job.
     *
     * @param string $name Name of the job.
     * @param array $data Further properties.
     * @return job The saved job.
     */
    private function create_job(string $name, array $data = []): job {
        $job = new job(0, (object) array_merge(['name' => $name, 'targetlevel' => CONTEXT_COURSECAT], $data));
        return $job->create();
    }

    /**
     * Give a job a course category as target and a rule for the role student.
     *
     * @param job $job The job.
     * @return string Name of the category.
     */
    private function add_content(job $job): string {
        global $DB;

        $category = $this->getDataGenerator()->create_category(['name' => 'Target category']);
        target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        return $category->name;
    }

    /**
     * Only users who may view the jobs can see the report.
     */
    public function test_can_view(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(report_access_exception::class);
        $this->render_report();
    }

    /**
     * The tab "Jobs" shows current jobs, the tab "Archive" archived ones.
     */
    public function test_tabs(): void {
        $this->create_job('Current job');
        $archived = $this->create_job('Old job');
        $archived->archive();

        $html = $this->render_report();
        $this->assertStringContainsString('Current job', $html);
        $this->assertStringNotContainsString('Old job', $html);

        $html = $this->render_report(true);
        $this->assertStringContainsString('Old job', $html);
        $this->assertStringNotContainsString('Current job', $html);
    }

    /**
     * The columns show folder, descriptions, targets, rules and status.
     */
    public function test_columns(): void {
        $folder = new folder(0, (object) ['name' => 'Winter term', 'description' => 'Folder notes']);
        $folder->create();
        $job = $this->create_job('Unenrol lock', [
            'folderid' => $folder->get('id'),
            'description' => 'Job notes',
        ]);
        $categoryname = $this->add_content($job);

        $html = $this->render_report();

        $this->assertStringContainsString('Winter term', $html);
        $this->assertStringContainsString('Folder notes', $html);
        $this->assertStringContainsString('Job notes', $html);
        $this->assertStringContainsString($categoryname, $html);
        $this->assertStringContainsString(get_capability_string('enrol/self:unenrolself'), $html);
        $this->assertStringContainsString(get_string('job_status_inactive', 'tool_capscheduler'), $html);
    }

    /**
     * The folder is shown once per group, in the first row of its jobs, which is marked as start of a group.
     */
    public function test_folder_groups(): void {
        $folder = new folder(0, (object) ['name' => 'Winter term']);
        $folder->create();
        $this->create_job('First', ['folderid' => $folder->get('id')]);
        $this->create_job('Second', ['folderid' => $folder->get('id')]);
        $this->create_job('Without folder');

        $html = $this->render_report();

        $this->assertSame(2, substr_count($html, 'tool-capscheduler-groupstart'));
        $this->assertSame(1, substr_count($html, 'folder=' . $folder->get('id')));
        $this->assertSame(1, substr_count($html, 'folder=-1'));
    }

    /**
     * Activating is only offered for jobs with targets, rules and an upcoming run; the archive offers restoring.
     */
    public function test_actions(): void {
        $this->create_job('Empty job');

        $html = $this->render_report();
        $this->assertStringContainsString(get_string('job_activate_requirements', 'tool_capscheduler'), $html);
        $this->assertStringNotContainsString('action=activate', $html);
        $this->assertStringContainsString('action=archive', $html);

        $job = $this->create_job('Complete job');
        $this->add_content($job);
        $job->set('scheduletype', job::SCHEDULE_LIST);
        $job->update();
        $job->set_runtimes([time() + DAYSECS]);

        $html = $this->render_report();
        $this->assertStringContainsString('action=activate', $html);

        $job = job::get_record(['id' => $job->get('id')]);
        $job->archive();

        $html = $this->render_report(true);
        $this->assertStringContainsString('action=restore', $html);
        $this->assertStringNotContainsString('action=archive', $html);
        $this->assertStringContainsString('action=delete', $html);
    }

    /**
     * Users who can only view the jobs get icons to view them and the export, but no actions that change them.
     */
    public function test_view_actions(): void {
        $this->add_content($this->create_job('Complete job'));
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('tool/capscheduler:view', CAP_ALLOW, $roleid, context_system::instance()->id);
        role_assign($roleid, $user->id, context_system::instance()->id);
        $this->setUser($user);

        $html = $this->render_report();

        $this->assertStringContainsString('Complete job', $html);
        $this->assertStringContainsString('precheck.php', $html);
        $this->assertStringContainsString('export.php', $html);
        $this->assertStringContainsString(get_string('job_view', 'tool_capscheduler'), $html);
        foreach (['action=activate', 'action=archive', 'action=duplicate', 'run.php'] as $action) {
            $this->assertStringNotContainsString($action, $html);
        }
    }
}
