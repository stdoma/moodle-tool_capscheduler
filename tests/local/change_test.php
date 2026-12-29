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
 * Unit tests for the log of the changes of a run.
 *
 * The tests follow the order of the methods in the class change.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(change::class)]
final class change_test extends \advanced_testcase {
    /**
     * Reset the database after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Start a run of a new job.
     *
     * @return run The running run.
     */
    private function create_run(): run {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        return run::start($job->create(), run::ORIGIN_MANUAL);
    }

    /**
     * Build a change for a capability with a result.
     *
     * @param string $capability Name of the capability.
     * @param int $result One of the RESULT_* constants.
     * @return \stdClass The change.
     */
    private function make_change(string $capability, int $result): \stdClass {
        return (object) [
            'contextid' => \context_system::instance()->id,
            'roleid' => 5,
            'capability' => $capability,
            'oldpermission' => CAP_INHERIT,
            'newpermission' => CAP_PROHIBIT,
            'result' => $result,
        ];
    }

    /**
     * add() logs the changes of a run and counts them per result; get_for_run() returns them in their
     * order, also in parts for paging.
     */
    public function test_add_and_get_for_run(): void {
        $run = $this->create_run();
        $counts = change::add($run->get('id'), [
            $this->make_change('enrol/self:unenrolself', change::RESULT_CHANGED),
            $this->make_change('moodle/course:view', change::RESULT_UNCHANGED),
        ]);
        $this->assertSame([
            change::RESULT_CHANGED => 1,
            change::RESULT_UNCHANGED => 1,
            change::RESULT_SKIPPED => 0,
            change::RESULT_ERROR => 0,
        ], $counts);
        $this->assertSame(0, array_sum(change::add($run->get('id'), [])));

        $changes = array_values(change::get_for_run($run->get('id')));
        $this->assertCount(2, $changes);
        $this->assertSame('enrol/self:unenrolself', $changes[0]->capability);
        $this->assertEquals(CAP_PROHIBIT, $changes[0]->newpermission);
        $this->assertNull($changes[0]->message);
        $this->assertSame([], change::get_for_run($run->get('id') + 1));

        // A part of them, for paging.
        $part = array_values(change::get_for_run($run->get('id'), 1, 1));
        $this->assertCount(1, $part);
        $this->assertSame('moodle/course:view', $part[0]->capability);
    }
}
