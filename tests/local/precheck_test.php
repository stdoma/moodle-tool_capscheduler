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
 * Unit tests for the precheck of a job.
 *
 * Each test builds a job with one target and one rule and checks the result
 * of the precheck for this combination.
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(precheck::class)]
final class precheck_test extends \advanced_testcase {
    /** @var string Capability used by most tests: self unenrolment, the main use case of the plugin. */
    private const CAPABILITY = 'enrol/self:unenrolself';

    /**
     * Reset the database after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Get the ID of the role student.
     *
     * @return int Role ID.
     */
    private function get_student_roleid(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    }

    /**
     * Create a job for course categories with one target and one rule.
     *
     * @param \context $context The target.
     * @param int $roleid The role of the rule.
     * @param int $permission The value the rule sets.
     * @param string $capability The capability of the rule.
     * @return job The job.
     */
    private function create_job(\context $context, int $roleid, int $permission, string $capability = self::CAPABILITY): job {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        target::add_to_job($job->get('id'), [$context->id]);
        rule::save_for_role($job->get('id'), $roleid, [$capability => $permission]);
        return new job($job->get('id'));
    }

    /**
     * Run the precheck and return its only item.
     *
     * @param job $job The job.
     * @return \stdClass The item.
     */
    private function get_only_item(job $job): \stdClass {
        $items = (new precheck($job))->get_items();
        $this->assertCount(1, $items);
        return reset($items);
    }

    /**
     * A job without targets and rules has errors on job level.
     */
    public function test_job_without_content(): void {
        $job = new job(0, (object) ['name' => 'Empty', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();

        $precheck = new precheck($job);

        $this->assertCount(2, $precheck->get_job_errors());
        $this->assertSame([], $precheck->get_items());
        $this->assertSame(precheck::STATUS_ERROR, $precheck->get_status());
        $this->assertTrue($precheck->has_errors());
    }

    /**
     * A normal change is ok and reports current value, target value and the affected categories and courses.
     */
    public function test_ok(): void {
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $subcategory = $generator->create_category(['parent' => $category->id]);
        $generator->create_course(['category' => $category->id]);
        $generator->create_course(['category' => $subcategory->id]);
        $job = $this->create_job(\context_coursecat::instance($category->id), $this->get_student_roleid(), CAP_PROHIBIT);

        $precheck = new precheck($job);
        $item = $this->get_only_item($job);

        $this->assertSame(precheck::STATUS_OK, $item->status);
        $this->assertNull($item->current);
        $this->assertSame(CAP_PROHIBIT, $item->target);
        $this->assertSame(1, $item->categories);
        $this->assertSame(2, $item->courses);
        $this->assertFalse($item->unchanged);
        $this->assertSame([], $item->messages);
        $this->assertFalse($precheck->has_errors());
        $this->assertFalse($precheck->has_warnings());
    }

    /**
     * A value that is already set is reported as unchanged.
     */
    public function test_unchanged(): void {
        $category = $this->getDataGenerator()->create_category();
        $context = \context_coursecat::instance($category->id);
        $roleid = $this->get_student_roleid();
        assign_capability(self::CAPABILITY, CAP_PROHIBIT, $roleid, $context->id);
        $job = $this->create_job($context, $roleid, CAP_PROHIBIT);

        $item = $this->get_only_item($job);

        $this->assertSame(precheck::STATUS_UNCHANGED, $item->status);
        $this->assertSame(CAP_PROHIBIT, $item->current);
        $this->assertTrue($item->unchanged);
    }

    /**
     * get_counts() counts the items per status.
     */
    public function test_get_counts(): void {
        $generator = $this->getDataGenerator();
        $first = $generator->create_category();
        $second = $generator->create_category();
        $roleid = $this->get_student_roleid();
        assign_capability(self::CAPABILITY, CAP_PROHIBIT, $roleid, \context_coursecat::instance($second->id)->id);

        $job = $this->create_job(\context_coursecat::instance($first->id), $roleid, CAP_PROHIBIT);
        target::add_to_job($job->get('id'), [\context_coursecat::instance($second->id)->id]);

        $counts = (new precheck(new job($job->get('id'))))->get_counts();

        $this->assertSame(1, $counts[precheck::STATUS_OK]);
        $this->assertSame(1, $counts[precheck::STATUS_UNCHANGED]);
        $this->assertSame(0, $counts[precheck::STATUS_WARNING]);
        $this->assertSame(0, $counts[precheck::STATUS_ERROR]);
    }

    /**
     * A deleted context is a warning; if no target exists anymore, the job has an error.
     */
    public function test_context_missing(): void {
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $job = $this->create_job(\context_coursecat::instance($category->id), $this->get_student_roleid(), CAP_PROHIBIT);

        \core_course_category::get($category->id)->delete_full(false);

        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_WARNING, $item->status);
        $precheck = new precheck($job);
        $this->assertSame([get_string('precheck_alltargetsmissing', 'tool_capscheduler')], $precheck->get_job_errors());
    }

    /**
     * A deleted role is an error.
     */
    public function test_role_missing(): void {
        $category = $this->getDataGenerator()->create_category();
        $roleid = create_role('Temporary role', 'temporaryrole', '');
        $job = $this->create_job(\context_coursecat::instance($category->id), $roleid, CAP_PROHIBIT);

        delete_role($roleid);

        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_ERROR, $item->status);
    }

    /**
     * A capability that no longer exists, e.g. after uninstalling its plugin, is an error.
     */
    public function test_capability_missing(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_category();
        $job = $this->create_job(\context_coursecat::instance($category->id), $this->get_student_roleid(), CAP_PROHIBIT);

        // Simulate an uninstalled plugin; the rule cannot be saved like this through the persistent.
        $DB->set_field(rule::TABLE, 'capability', 'tool/doesnotexist:anything', ['jobid' => $job->get('id')]);

        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_ERROR, $item->status);
    }

    /**
     * "Prohibit" in a parent category is a warning, unless the job prohibits as well.
     */
    public function test_prohibit_above(): void {
        $generator = $this->getDataGenerator();
        $parent = $generator->create_category();
        $child = $generator->create_category(['parent' => $parent->id]);
        $roleid = $this->get_student_roleid();
        assign_capability(self::CAPABILITY, CAP_PROHIBIT, $roleid, \context_coursecat::instance($parent->id)->id);

        $job = $this->create_job(\context_coursecat::instance($child->id), $roleid, CAP_ALLOW);
        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_WARNING, $item->status);
        $this->assertTrue((new precheck($job))->has_warnings());

        $job = $this->create_job(\context_coursecat::instance($child->id), $roleid, CAP_PROHIBIT);
        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_OK, $item->status);
    }

    /**
     * Overrides below the target with a different value are a warning.
     */
    public function test_overrides_below(): void {
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id]);
        $roleid = $this->get_student_roleid();
        assign_capability(self::CAPABILITY, CAP_ALLOW, $roleid, \context_course::instance($course->id)->id);

        $job = $this->create_job(\context_coursecat::instance($category->id), $roleid, CAP_PREVENT);

        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_WARNING, $item->status);
        $this->assertCount(1, $item->messages);
        // Every message has a short version for narrow screens.
        $this->assertSame([get_string('precheck_overridesbelow_short', 'tool_capscheduler', 1)], $item->shortmessages);
    }

    /**
     * A capability with risks is a warning.
     */
    public function test_risks(): void {
        $risky = null;
        foreach (rule::get_capabilities(CONTEXT_COURSECAT) as $capability) {
            if ($capability->riskbitmask) {
                $risky = $capability->name;
                break;
            }
        }
        $this->assertNotNull($risky, 'Precondition: there must be a capability with risks.');
        $category = $this->getDataGenerator()->create_category();

        $job = $this->create_job(\context_coursecat::instance($category->id), $this->get_student_roleid(), CAP_PROHIBIT, $risky);

        $item = $this->get_only_item($job);
        $this->assertSame(precheck::STATUS_WARNING, $item->status);
        // On narrow screens only the names of the risks are shown, without the sentence around them.
        $this->assertStringContainsString(reset($item->shortmessages), reset($item->messages));
        $this->assertNotSame(reset($item->messages), reset($item->shortmessages));
    }
}
