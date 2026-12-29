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
 * Unit tests for the rule persistent.
 *
 * Covers the validation of job, role, capability and permission, the
 * deactivation of the job, the helpers get_permission_names() and
 * get_capability_options() and saving the rules of one role with
 * save_for_role().
 *
 * The tests follow the order of the methods in the rule class. The common
 * behaviour of job_item is tested in detail in target_test.
 *
 * Run with:
 * vendor/bin/phpunit --filter tool_capscheduler\\local\\rule_test
 *
 * @package    tool_capscheduler
 * @category   test
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(rule::class)]
final class rule_test extends \advanced_testcase {
    /**
     * Create and save a job for the given target level.
     *
     * @param int $targetlevel CONTEXT_COURSECAT or CONTEXT_COURSE.
     * @return job The saved (inactive) job.
     */
    private function create_job(int $targetlevel = CONTEXT_COURSECAT): job {
        $job = new job(0, (object) ['name' => 'Test job', 'targetlevel' => $targetlevel]);
        return $job->create();
    }

    /**
     * Get the ID of the standard student role.
     *
     * @return int Role ID.
     */
    private function get_student_roleid(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    }

    /**
     * Build a rule that is valid unless a field is overridden.
     *
     * By default: student role, enrol/self:unenrolself, prohibit. The rule is
     * not saved, so each test can decide whether it expects create() to
     * succeed or to fail.
     *
     * @param job $job The job the rule belongs to.
     * @param array $overrides Field values that replace the defaults.
     * @return rule The unsaved rule.
     */
    private function build_rule(job $job, array $overrides = []): rule {
        $data = array_merge([
            'jobid' => $job->get('id'),
            'roleid' => $this->get_student_roleid(),
            'capability' => 'enrol/self:unenrolself',
            'permission' => CAP_PROHIBIT,
        ], $overrides);
        return new rule(0, (object) $data);
    }

    /**
     * A complete rule can be saved.
     */
    public function test_valid_rule(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $rule = $this->build_rule($job)->create();

        $this->assertNotEmpty($rule->get('id'));
    }

    /**
     * Only the four Moodle permission values are accepted.
     */
    public function test_invalid_permission(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $this->expectException(\core\invalid_persistent_exception::class);
        $this->build_rule($job, ['permission' => 5])->create();
    }

    /**
     * Reverse jobs cannot have rules of their own.
     */
    public function test_reverse_job_has_no_rules(): void {
        $this->resetAfterTest();
        $original = $this->create_job();
        $reverse = new job(0, (object) [
            'name' => 'Reverse',
            'targetlevel' => CONTEXT_COURSECAT,
            'reverseofjobid' => $original->get('id'),
        ]);
        $reverse->create();

        $this->expectException(\core\invalid_persistent_exception::class);
        $this->build_rule($reverse)->create();
    }

    /**
     * Rules of an archived job cannot be saved.
     */
    public function test_archived_job_rejects_rules(): void {
        global $DB;
        $this->resetAfterTest();
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]);
        $job->create();
        $job->archive();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);

        $this->expectException(\core\invalid_persistent_exception::class);
        rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PROHIBIT]);
    }

    /**
     * A role that does not exist is rejected.
     */
    public function test_role_must_exist(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $this->expectException(\core\invalid_persistent_exception::class);
        $this->build_rule($job, ['roleid' => 999999])->create();
    }

    /**
     * An unknown capability is rejected.
     */
    public function test_capability_must_exist(): void {
        $this->resetAfterTest();
        $job = $this->create_job();

        $this->expectException(\core\invalid_persistent_exception::class);
        $this->build_rule($job, ['capability' => 'tool/capscheduler:doesnotexist'])->create();
    }

    /**
     * A capability that cannot be overridden at the target level is rejected.
     *
     * moodle/category:manage exists for course categories, but not for courses.
     */
    public function test_capability_must_match_target_level(): void {
        $this->resetAfterTest();
        $job = $this->create_job(CONTEXT_COURSE);

        $this->expectException(\core\invalid_persistent_exception::class);
        $this->build_rule($job, ['capability' => 'moodle/category:manage'])->create();
    }

    /**
     * The same role and capability can only be used once per job.
     */
    public function test_duplicate_rule_not_allowed(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $this->build_rule($job)->create();

        $this->expectException(\core\invalid_persistent_exception::class);
        $this->build_rule($job, ['permission' => CAP_PREVENT])->create();
    }

    /**
     * Creating a rule deactivates its job (behaviour inherited from job_item).
     */
    public function test_create_deactivates_job(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $job->set('enabled', 1);
        $job->update();
        $this->assertTrue((bool) job::get_record(['id' => $job->get('id')])->get('enabled'), 'Precondition: job must be active.');

        $this->build_rule($job)->create();

        $this->assertFalse((bool) job::get_record(['id' => $job->get('id')])->get('enabled'));
    }

    /**
     * get_permission_names() returns a name for each of the four permission values.
     */
    public function test_get_permission_names(): void {
        $names = rule::get_permission_names();

        $this->assertEquals([CAP_INHERIT, CAP_ALLOW, CAP_PREVENT, CAP_PROHIBIT], array_keys($names));
        $this->assertEquals(get_string('prohibit', 'role'), $names[CAP_PROHIBIT]);
    }

    /**
     * get_capabilities() returns full records, grouped by context level and component.
     */
    public function test_get_capabilities(): void {
        $this->resetAfterTest();

        $capabilities = rule::get_capabilities(CONTEXT_COURSECAT);
        $byname = array_column($capabilities, null, 'name');

        $this->assertArrayHasKey('enrol/self:unenrolself', $byname);
        $this->assertEquals('enrol_self', $byname['enrol/self:unenrolself']->component);
        $this->assertArrayHasKey('moodle/category:manage', $byname);

        // The first capabilities are the category ones, like on the Moodle permissions page.
        $first = reset($capabilities);
        $this->assertEquals(CONTEXT_COURSECAT, (int) $first->contextlevel);
    }

    /**
     * get_capability_options() offers category capabilities only for category jobs.
     *
     * Both lists contain course capabilities such as enrol/self:unenrolself.
     * moodle/category:manage is only offered for course categories, and
     * moodle/site:config (system level) is offered for neither.
     */
    public function test_get_capability_options(): void {
        $this->resetAfterTest();

        $categoryoptions = rule::get_capability_options(CONTEXT_COURSECAT);
        $courseoptions = rule::get_capability_options(CONTEXT_COURSE);

        $this->assertArrayHasKey('enrol/self:unenrolself', $categoryoptions);
        $this->assertArrayHasKey('enrol/self:unenrolself', $courseoptions);
        $this->assertArrayHasKey('moodle/category:manage', $categoryoptions);
        $this->assertArrayNotHasKey('moodle/category:manage', $courseoptions);
        $this->assertArrayNotHasKey('moodle/site:config', $categoryoptions);
        $this->assertArrayNotHasKey('moodle/site:config', $courseoptions);
    }

    /**
     * save_for_role() creates, updates and removes rules, leaves unlisted capabilities alone and counts the changes.
     */
    public function test_save_for_role(): void {
        $this->resetAfterTest();
        $job = $this->create_job();
        $roleid = $this->get_student_roleid();

        // First save: two new rules.
        $changed = rule::save_for_role($job->get('id'), $roleid, [
            'enrol/self:unenrolself' => CAP_PROHIBIT,
            'moodle/course:view' => CAP_PREVENT,
        ]);
        $this->assertSame(2, $changed);
        $this->assertEquals(2, rule::count_records(['jobid' => $job->get('id')]));

        // Second save: update one rule, remove the other, do not mention a third capability.
        $changed = rule::save_for_role($job->get('id'), $roleid, [
            'enrol/self:unenrolself' => CAP_PREVENT,
            'moodle/course:view' => null,
        ]);
        $this->assertSame(2, $changed);
        $rules = rule::get_records(['jobid' => $job->get('id')]);
        $this->assertCount(1, $rules);
        $rule = reset($rules);
        $this->assertEquals('enrol/self:unenrolself', $rule->get('capability'));
        $this->assertEquals(CAP_PREVENT, (int) $rule->get('permission'));

        // Saving the same again changes nothing.
        $this->assertSame(0, rule::save_for_role($job->get('id'), $roleid, ['enrol/self:unenrolself' => CAP_PREVENT]));
    }

    /**
     * save_for_role() saves nothing if one of the capabilities is invalid.
     */
    public function test_save_for_role_is_all_or_nothing(): void {
        $this->resetAfterTest();
        // The rollback must really reach the database; on PostgreSQL the test itself runs in a transaction.
        $this->preventResetByRollback();
        $job = $this->create_job();

        try {
            rule::save_for_role($job->get('id'), $this->get_student_roleid(), [
                'enrol/self:unenrolself' => CAP_PROHIBIT,
                'moodle/site:config' => CAP_PROHIBIT,
            ]);
            $this->fail('An exception was expected.');
        } catch (\core\invalid_persistent_exception $e) {
            $this->assertEquals(0, rule::count_records(['jobid' => $job->get('id')]));
        }
    }
}
