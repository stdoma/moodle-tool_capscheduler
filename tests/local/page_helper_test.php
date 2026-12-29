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
 * Unit tests for parts of pages that contain logic.
 *
 * Only methods that decide what is shown are tested here, not the plain
 * output. The tests follow the order of the methods in the class page_helper.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(page_helper::class)]
final class page_helper_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a job for course categories with one rule and a new course category per target.
     *
     * @param int $targets Number of targets.
     * @return array The job and the contexts of its targets.
     */
    private function create_job(int $targets): array {
        global $DB;

        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        $contexts = [];
        for ($i = 0; $i < $targets; $i++) {
            $contexts[] = \context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        }
        target::add_to_job($job->get('id'), array_map(fn(\context_coursecat $context): int => $context->id, $contexts));
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
        return [new job($job->get('id')), $contexts];
    }

    /**
     * task_info() shows the interval of the scheduled task, or a warning if it is disabled.
     */
    public function test_task_info(): void {
        $this->assertStringContainsString(format_time(5 * MINSECS), page_helper::task_info());

        $task = \core\task\manager::get_scheduled_task(\tool_capscheduler\task\run_jobs::class);
        $task->set_disabled(true);
        \core\task\manager::configure_scheduled_task($task);
        $this->assertStringContainsString(
            get_string('setting_task_disabled', 'tool_capscheduler', $task->get_name()),
            page_helper::task_info()
        );
    }

    /**
     * short_maxdelay_notice() is empty if all jobs can run, otherwise it lists the jobs that cannot.
     */
    public function test_short_maxdelay_notice(): void {
        [$job] = $this->create_job(1);
        $this->assertSame('', page_helper::short_maxdelay_notice());

        $job->set('maxdelay', MINSECS);
        $job->update();
        $notice = page_helper::short_maxdelay_notice();
        $this->assertStringContainsString('Job', $notice);
        $this->assertStringContainsString('edit.php?id=' . $job->get('id'), $notice);
    }

    /**
     * escape() escapes plain text and names formatted by Moodle exactly once.
     */
    public function test_escape(): void {
        $this->assertSame('Teaching &amp; Studies', page_helper::escape('Teaching & Studies'));
        $this->assertSame('Teaching &amp; Studies', page_helper::escape(format_string('Teaching & Studies')));
        $this->assertSame('&lt;b&gt;', page_helper::escape('&lt;b&gt;'));
        $this->assertSame('&quot;A&quot;', page_helper::escape('"A"'));
    }

    /**
     * precheck_problems() shows a note without problems, otherwise the errors and warnings up to the limit.
     */
    public function test_precheck_problems(): void {
        [$job, $contexts] = $this->create_job(3);
        $html = page_helper::precheck_problems(new precheck($job), null);
        $this->assertStringContainsString(get_string('precheck_noproblems', 'tool_capscheduler'), $html);

        // Deleted targets are warnings; with all targets deleted, the job has an error as a whole.
        $this->redirectMessages();
        foreach ($contexts as $context) {
            \core_course_category::get($context->instanceid)->delete_full(false);
        }
        $precheck = new precheck($job);
        $html = page_helper::precheck_problems($precheck, 2);
        $this->assertStringContainsString(get_string('precheck_alltargetsmissing', 'tool_capscheduler'), $html);
        $this->assertStringContainsString(get_string('precheck_showall', 'tool_capscheduler', 3), $html);

        // Without limit, there is no link to all of them.
        $html = page_helper::precheck_problems($precheck, null);
        $this->assertStringNotContainsString(get_string('precheck_showall', 'tool_capscheduler', 3), $html);
    }

    /**
     * get_detail_limit() is 50 by default and null for "All".
     */
    public function test_get_detail_limit(): void {
        $this->assertSame(50, page_helper::get_detail_limit());

        set_config('detailrows', 10, 'tool_capscheduler');
        $this->assertSame(10, page_helper::get_detail_limit());

        set_config('detailrows', 0, 'tool_capscheduler');
        $this->assertNull(page_helper::get_detail_limit());
    }
}
