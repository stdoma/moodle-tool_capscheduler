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
 * Unit tests for the actions on several jobs.
 *
 * The tests follow the order of the methods in the class bulk.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(bulk::class)]
final class bulk_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin for the course categories.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create and save a job.
     *
     * @param string $name Name of the job.
     * @param bool $complete Give the job a target, a rule and an upcoming run, so it can be activated.
     * @return job The saved job.
     */
    private function create_job(string $name, bool $complete = false): job {
        global $DB;

        $job = new job(0, (object) ['name' => $name, 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        if ($complete) {
            $category = $this->getDataGenerator()->create_category();
            target::add_to_job($job->get('id'), [\context_coursecat::instance($category->id)->id]);
            $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
            rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
            $job->set('scheduletype', job::SCHEDULE_LIST);
            $job->update();
            $job->set_runtimes([time() + DAYSECS]);
        }
        return $job;
    }

    /**
     * Load a job again from the database.
     *
     * @param job $job The job.
     * @return job|false The job as stored, or false if it was deleted.
     */
    private function reload(job $job) {
        return job::get_record(['id' => $job->get('id')]);
    }

    /**
     * The tabs offer their own actions; users who can only view the jobs only get the export.
     */
    public function test_get_actions(): void {
        $this->assertSame(bulk::JOB_ACTIONS, array_keys(bulk::get_actions(false)));
        $this->assertSame(bulk::ARCHIVE_ACTIONS, array_keys(bulk::get_actions(true)));

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame(bulk::VIEW_ACTIONS, array_keys(bulk::get_actions(false)));
        $this->assertSame(bulk::VIEW_ACTIONS, array_keys(bulk::get_actions(true)));
    }

    /**
     * Every action has a name, unknown actions are rejected.
     */
    public function test_get_label(): void {
        $this->assertSame(get_string('job_move', 'tool_capscheduler'), bulk::get_label('move'));

        $this->expectException(\coding_exception::class);
        bulk::get_label('unknown');
    }

    /**
     * check() gives the reason why a job is skipped, or null.
     */
    public function test_check(): void {
        $empty = $this->create_job('Empty');
        $complete = $this->create_job('Complete', true);

        $this->assertSame(get_string('bulk_skip_requirements', 'tool_capscheduler'), bulk::check('activate', $empty));
        $this->assertNull(bulk::check('activate', $complete));
        $this->assertSame(get_string('bulk_skip_inactive', 'tool_capscheduler'), bulk::check('deactivate', $complete));
        $this->assertSame(get_string('bulk_skip_notarchived', 'tool_capscheduler'), bulk::check('delete', $empty));
        $this->assertSame(get_string('bulk_skip_precheck', 'tool_capscheduler'), bulk::check('run', $empty));
        $this->assertNull(bulk::check('run', $complete));
        $this->assertNull(bulk::check('archive', $empty));

        $complete->activate();
        $this->assertSame(get_string('bulk_skip_active', 'tool_capscheduler'), bulk::check('activate', $complete));
        $this->assertNull(bulk::check('deactivate', $complete));

        $empty->archive();
        $this->assertSame(get_string('bulk_skip_archived', 'tool_capscheduler'), bulk::check('archive', $empty));
        $this->assertNull(bulk::check('restore', $empty));
        $this->assertNull(bulk::check('delete', $empty));
    }

    /**
     * execute() processes the jobs that pass the check and reports the others.
     */
    public function test_execute(): void {
        $empty = $this->create_job('Empty');
        $complete = $this->create_job('Complete', true);

        // Activate: the empty job is skipped, unknown IDs are ignored.
        $result = bulk::execute('activate', [$empty->get('id'), $complete->get('id'), -1]);
        $this->assertSame(['Complete'], $result->done);
        $this->assertCount(1, $result->skipped);
        $this->assertSame('Empty', $result->skipped[0]->name);
        $this->assertTrue((bool) $this->reload($complete)->get('enabled'));

        // Deactivate.
        bulk::execute('deactivate', [$complete->get('id')]);
        $this->assertFalse((bool) $this->reload($complete)->get('enabled'));

        // Run: an inactive job runs as well; the empty job is skipped because of the precheck.
        $result = bulk::execute('run', [$empty->get('id'), $complete->get('id')]);
        $this->assertSame(['Complete'], $result->done);
        $this->assertSame('Empty', $result->skipped[0]->name);

        // Move to a folder and back to no folder.
        $folder = new folder(0, (object) ['name' => 'Folder']);
        $folder->create();
        bulk::execute('move', [$empty->get('id'), $complete->get('id')], $folder->get('id'));
        $this->assertEquals($folder->get('id'), $this->reload($empty)->get('folderid'));
        bulk::execute('move', [$empty->get('id')], 0);
        $this->assertNull($this->reload($empty)->get('folderid'));

        // Archive, restore and delete.
        bulk::execute('archive', [$empty->get('id'), $complete->get('id')]);
        $this->assertTrue((bool) $this->reload($empty)->get('archived'));
        bulk::execute('restore', [$complete->get('id')]);
        $this->assertFalse((bool) $this->reload($complete)->get('archived'));
        $result = bulk::execute('delete', [$empty->get('id'), $complete->get('id')]);
        $this->assertSame(['Empty'], $result->done);
        $this->assertFalse($this->reload($empty));
        $this->assertNotFalse($this->reload($complete));
    }

    /**
     * The message names the number of processed jobs and lists the skipped ones with their reason.
     */
    public function test_result_message(): void {
        $result = (object) [
            'done' => ['One', 'Two'],
            'skipped' => [(object) ['name' => 'Three', 'reason' => 'already active']],
        ];
        $message = bulk::result_message('activate', $result);

        $this->assertStringContainsString(get_string('bulk_done', 'tool_capscheduler', (object) [
            'action' => get_string('job_activate', 'tool_capscheduler'),
            'count' => 2,
        ]), $message);
        $this->assertStringContainsString('Three – already active', $message);
    }
}
