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
 * Unit tests for the notifications of the plugin.
 *
 * The tests follow the order of the methods in the class notifier.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(notifier::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\task\send_notification::class)]
final class notifier_test extends \advanced_testcase {
    /**
     * Reset the database after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Make a new user a site administrator.
     *
     * @return \stdClass The user.
     */
    private function create_admin(): \stdClass {
        global $CFG;

        $user = $this->getDataGenerator()->create_user();
        set_config('siteadmins', $CFG->siteadmins . ',' . $user->id);
        return $user;
    }

    /**
     * Make a new user a manager of the plugin by a role assignment in the system context.
     *
     * @param array $record Fields of the user, e.g. firstname or suspended.
     * @return \stdClass The user.
     */
    private function create_manager(array $record = []): \stdClass {
        $user = $this->getDataGenerator()->create_user($record);
        $roleid = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        assign_capability('tool/capscheduler:view', CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $user->id, $context->id);
        return $user;
    }

    /**
     * Create a job with its own recipients.
     *
     * @param int $mode Recipient mode, one of job::RECIPIENTS_*.
     * @param int[] $userids Recipients of the job.
     * @return job The job.
     */
    private function create_job(int $mode, array $userids): job {
        $job = new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT, 'recipientmode' => $mode]);
        $job->create();
        $job->set_recipients($userids);
        return $job;
    }

    /**
     * Get the user IDs of a list of users, as sorted integers.
     *
     * @param \stdClass[] $users Users, keyed by ID.
     * @return int[] User IDs.
     */
    private function ids(array $users): array {
        $ids = array_map('intval', array_keys($users));
        sort($ids);
        return $ids;
    }

    /**
     * Data of a notification about a deleted target, see cleanup::build_message().
     *
     * @return \stdClass The data.
     */
    private function get_data(): \stdClass {
        return (object) [
            'name' => 'Old term',
            'jobs' => [(object) ['id' => 1, 'name' => 'Job', 'deactivated' => true]],
            'cleaned' => true,
        ];
    }

    /**
     * Without selection all site administrators are recipients, otherwise the selected ones.
     */
    public function test_get_recipients(): void {
        $admin = $this->create_admin();
        $this->assertEqualsCanonicalizing([get_admin()->id, $admin->id], array_keys(notifier::get_recipients()));

        set_config('recipients', $admin->id, 'tool_capscheduler');
        $this->assertSame([(int) $admin->id], array_map('intval', array_keys(notifier::get_recipients())));

        // A selected user who is no site administrator anymore is left out; then all administrators get it.
        set_config('recipients', $this->getDataGenerator()->create_user()->id, 'tool_capscheduler');
        $this->assertCount(2, notifier::get_recipients());
    }

    /**
     * Without a valid selection in the setting, all site administrators are the global recipients.
     */
    public function test_uses_all_admins(): void {
        $this->assertTrue(notifier::uses_all_admins());

        $admin = $this->create_admin();
        set_config('recipients', $admin->id, 'tool_capscheduler');
        $this->assertFalse(notifier::uses_all_admins());

        set_config('recipients', $this->getDataGenerator()->create_user()->id, 'tool_capscheduler');
        $this->assertTrue(notifier::uses_all_admins());
    }

    /**
     * The recipient mode of a job decides about its recipients; if none of its own is left, the global ones get it.
     */
    public function test_get_recipients_of_job(): void {
        $admin = $this->create_admin();
        set_config('recipients', $admin->id, 'tool_capscheduler');
        $manager = $this->create_manager();
        $job = $this->create_job(job::RECIPIENTS_GLOBAL, [$manager->id]);

        $this->assertSame([(int) $admin->id], $this->ids(notifier::get_recipients($job->get('id'))));

        $job->set('recipientmode', job::RECIPIENTS_ADD);
        $job->update();
        $this->assertSame($this->ids([$admin->id => 1, $manager->id => 1]), $this->ids(notifier::get_recipients($job->get('id'))));

        $job->set('recipientmode', job::RECIPIENTS_REPLACE);
        $job->update();
        $this->assertSame([(int) $manager->id], $this->ids(notifier::get_recipients($job->get('id'))));

        // Without the capability the manager is left out; then the global recipients get it.
        role_unassign_all(['userid' => $manager->id, 'contextid' => \context_system::instance()->id]);
        $this->assertSame([(int) $admin->id], $this->ids(notifier::get_recipients($job->get('id'))));
    }

    /**
     * Site administrators and users with the capability can be selected, sorted by name; others and suspended users not.
     */
    public function test_get_eligible_users(): void {
        $manager = $this->create_manager(['firstname' => 'Aaron', 'lastname' => 'Aal']);
        $suspended = $this->create_manager(['suspended' => 1]);
        $user = $this->getDataGenerator()->create_user();

        $users = notifier::get_eligible_users();

        $this->assertSame([(int) $manager->id, (int) get_admin()->id], array_map('intval', array_keys($users)));
        $this->assertArrayNotHasKey($suspended->id, $users);
        $this->assertArrayNotHasKey($user->id, $users);
    }

    /**
     * Only site administrators and users with the capability can be notified, not deleted or suspended ones.
     */
    public function test_is_eligible(): void {
        $manager = $this->create_manager();
        $deleted = $this->create_manager();
        delete_user($deleted);

        $this->assertTrue(notifier::is_eligible(get_admin()));
        $this->assertTrue(notifier::is_eligible($manager));
        $this->assertFalse(notifier::is_eligible($this->getDataGenerator()->create_user()));
        $this->assertFalse(notifier::is_eligible($this->create_manager(['suspended' => 1])));
        $this->assertFalse(notifier::is_eligible(\core_user::get_user($deleted->id)));
    }

    /**
     * Selected recipients who can no longer be notified are found, but only if the job uses its own recipients.
     */
    public function test_get_invalid_recipients(): void {
        $manager = $this->create_manager();
        $user = $this->getDataGenerator()->create_user();
        $job = $this->create_job(job::RECIPIENTS_REPLACE, [$manager->id, $user->id]);

        $this->assertSame([(int) $user->id], notifier::get_invalid_recipients($job->get('id')));

        $job->set('recipientmode', job::RECIPIENTS_GLOBAL);
        $job->update();
        $this->assertSame([], notifier::get_invalid_recipients($job->get('id')));
    }

    /**
     * send() queues one task per recipient; the messages are sent when the tasks run.
     *
     * A recipient who is no site administrator anymore when the task runs is skipped.
     */
    public function test_send(): void {
        $admin = $this->create_admin();
        $sink = $this->redirectMessages();

        notifier::send('targetdeleted', $this->get_data());
        $this->assertCount(2, \core\task\manager::get_adhoc_tasks('\tool_capscheduler\task\send_notification'));
        $this->assertCount(0, $sink->get_messages());

        set_config('siteadmins', get_admin()->id);
        $this->runAdhocTasks('\tool_capscheduler\task\send_notification');
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertNotEquals($admin->id, $messages[0]->useridto);
    }

    /**
     * For a notification about jobs, every recipient gets the jobs he or she is a recipient of, and the invalid ones.
     */
    public function test_send_about_jobs(): void {
        set_config('recipients', get_admin()->id, 'tool_capscheduler');
        $manager1 = $this->create_manager();
        $manager2 = $this->create_manager();
        $job1 = $this->create_job(job::RECIPIENTS_ADD, [$manager1->id]);
        $job2 = $this->create_job(job::RECIPIENTS_REPLACE, [$manager2->id, $this->getDataGenerator()->create_user()->id]);

        notifier::send('targetdeleted', $this->get_data(), [$job1->get('id'), $job2->get('id')]);

        $queued = [];
        foreach (\core\task\manager::get_adhoc_tasks('\tool_capscheduler\task\send_notification') as $task) {
            $customdata = $task->get_custom_data();
            $queued[(int) $customdata->userid] = [$customdata->data->jobids, $customdata->data->invalidjobids];
        }
        ksort($queued);

        $expected = [
            (int) get_admin()->id => [[(int) $job1->get('id')], []],
            (int) $manager1->id => [[(int) $job1->get('id')], []],
            (int) $manager2->id => [[(int) $job2->get('id')], [(int) $job2->get('id')]],
        ];
        ksort($expected);
        $this->assertSame($expected, $queued);
    }

    /**
     * deliver() builds the text of the notification and sends it to the recipient at once.
     */
    public function test_deliver(): void {
        $sink = $this->redirectMessages();

        notifier::deliver(get_admin(), 'targetdeleted', $this->get_data());

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('tool_capscheduler', $messages[0]->component);
        $this->assertSame(get_string('message_targetdeleted_subject', 'tool_capscheduler', 'Old term'), $messages[0]->subject);
        $this->assertStringContainsString(
            get_string('message_targetdeleted_deactivated', 'tool_capscheduler'),
            $messages[0]->fullmessagehtml
        );
    }

    /**
     * deliver() adds a note with a link for every job whose recipients need to be checked.
     */
    public function test_deliver_invalid_recipients(): void {
        $job = $this->create_job(job::RECIPIENTS_REPLACE, [$this->getDataGenerator()->create_user()->id]);
        $data = $this->get_data();
        $data->invalidjobids = [$job->get('id')];
        $sink = $this->redirectMessages();

        notifier::deliver(get_admin(), 'targetdeleted', $data);

        $html = $sink->get_messages()[0]->fullmessagehtml;
        $url = new \moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $job->get('id')]);
        $this->assertStringContainsString($url->out(), $html);
    }

    /**
     * deliver() refuses unknown message types.
     */
    public function test_deliver_unknown(): void {
        $this->expectException(\coding_exception::class);
        notifier::deliver(get_admin(), 'unknown', $this->get_data());
    }
}
