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

namespace tool_capscheduler\privacy;

use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_capscheduler\local\job;
use tool_capscheduler\local\run;

/**
 * Unit tests for the privacy provider.
 *
 * The tests follow the order of the methods in the class provider.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass User who changed the job last. */
    private \stdClass $editor;

    /** @var \stdClass User who started a run. */
    private \stdClass $starter;

    /** @var \stdClass User who is an additional recipient of the job. */
    private \stdClass $recipient;

    /** @var \stdClass User who is a global recipient. */
    private \stdClass $global;

    /** @var \stdClass User without data. */
    private \stdClass $other;

    /** @var job The job. */
    private job $job;

    /**
     * Create an active job with data of four users, and a fifth user without data.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->editor = $generator->create_user();
        $this->starter = $generator->create_user();
        $this->recipient = $generator->create_user();
        $this->global = $generator->create_user();
        $this->other = $generator->create_user();

        $this->setUser($this->editor);
        $job = (new job(0, (object) ['name' => 'Job', 'targetlevel' => CONTEXT_COURSECAT]))->create();
        $DB->set_field(job::TABLE, 'enabled', 1, ['id' => $job->get('id')]);
        $this->job = new job($job->get('id'));

        $this->setUser($this->starter);
        run::start($this->job, run::ORIGIN_MANUAL);
        $this->setUser();

        $recipient = (object) ['jobid' => $this->job->get('id'), 'userid' => $this->recipient->id];
        $DB->insert_record(provider::RECIPIENT_TABLE, $recipient);
        set_config('recipients', $this->global->id . ',' . get_admin()->id, 'tool_capscheduler');
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Check whether a user still has data in the plugin.
     *
     * @param \stdClass $user The user.
     * @return bool True if the system context is listed for the user.
     */
    private function has_data(\stdClass $user): bool {
        return in_array(SYSCONTEXTID, provider::get_contexts_for_userid($user->id)->get_contextids());
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Metadata.

    /**
     * The metadata names all tables with personal data and the messages.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('tool_capscheduler'))->get_collection();

        $names = array_map(fn($item): string => $item->get_name(), $items);
        $this->assertCount(count(provider::MODIFIED) + 2, $names);
        $this->assertContains(provider::RECIPIENT_TABLE, $names);
        $this->assertContains(run::TABLE, $names);
        $this->assertContains('core_message', $names);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Contexts and users.

    /**
     * Every kind of data leads to the system context; users without data have none.
     */
    public function test_get_contexts_for_userid(): void {
        $this->assertTrue($this->has_data($this->editor));
        $this->assertTrue($this->has_data($this->starter));
        $this->assertTrue($this->has_data($this->recipient));
        $this->assertTrue($this->has_data($this->global));
        $this->assertFalse($this->has_data($this->other));
    }

    /**
     * All users with data are found in the system context, none in other contexts.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist(context_system::instance(), 'tool_capscheduler');
        provider::get_users_in_context($userlist);
        $expected = [$this->editor->id, $this->starter->id, $this->recipient->id, $this->global->id, get_admin()->id];
        $this->assertEqualsCanonicalizing($expected, $userlist->get_userids());

        $course = $this->getDataGenerator()->create_course();
        $userlist = new userlist(\context_course::instance($course->id), 'tool_capscheduler');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Export.

    /**
     * The export has the notifications, the runs started and the records changed last, each only if there are any.
     */
    public function test_export_user_data(): void {
        $context = context_system::instance();
        $plugin = get_string('pluginname', 'tool_capscheduler');
        $recipients = [$plugin, get_string('privacy:path:recipients', 'tool_capscheduler')];
        $runs = [$plugin, get_string('privacy:path:runs', 'tool_capscheduler')];
        $modified = [$plugin, get_string('privacy:path:modified', 'tool_capscheduler')];

        $this->export_context_data_for_user($this->recipient->id, $context, 'tool_capscheduler');
        $writer = writer::with_context($context);
        $data = $writer->get_data($recipients);
        $this->assertSame(get_string('no'), $data->globalrecipient);
        $this->assertSame('Job', $data->jobs[0]['name']);
        $this->assertEmpty($writer->get_data($runs));

        writer::reset();
        $this->export_context_data_for_user($this->starter->id, $context, 'tool_capscheduler');
        $writer = writer::with_context($context);
        $data = $writer->get_data($runs);
        $this->assertCount(1, $data->runs);
        $this->assertSame(get_string('run_origin_manual', 'tool_capscheduler'), $data->runs[0]['origin']);
        $data = $writer->get_data($modified);
        $this->assertCount(1, $data->run);

        writer::reset();
        $this->export_context_data_for_user($this->editor->id, $context, 'tool_capscheduler');
        $data = writer::with_context($context)->get_data($modified);
        $this->assertSame('Job', $data->job[0]['name']);

        writer::reset();
        $this->export_context_data_for_user($this->global->id, $context, 'tool_capscheduler');
        $data = writer::with_context($context)->get_data($recipients);
        $this->assertSame(get_string('yes'), $data->globalrecipient);
        $this->assertSame([], $data->jobs);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Deletion (anonymisation).

    /**
     * Deleting all data of the system context anonymises everything; the job and the run stay.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        provider::delete_data_for_all_users_in_context(context_system::instance());

        $this->assertFalse($this->has_data($this->editor));
        $this->assertFalse($this->has_data($this->starter));
        $this->assertFalse($this->has_data($this->recipient));
        $this->assertFalse($this->has_data($this->global));
        $this->assertSame('', get_config('tool_capscheduler', 'recipients'));
        $this->assertEquals(1, $DB->get_field(job::TABLE, 'enabled', ['id' => $this->job->get('id')]));
        $this->assertEquals(1, $DB->count_records(run::TABLE));
    }

    /**
     * Deleting the data of one user only anonymises this user; the job stays active.
     */
    public function test_delete_data_for_user(): void {
        global $DB;

        foreach ([$this->editor, $this->starter, $this->recipient, $this->global] as $user) {
            $contextlist = new approved_contextlist($user, 'tool_capscheduler', [SYSCONTEXTID]);
            provider::delete_data_for_user($contextlist);
            $this->assertFalse($this->has_data($user));
        }

        $this->assertEquals(0, $DB->get_field(job::TABLE, 'usermodified', ['id' => $this->job->get('id')]));
        $this->assertNull($DB->get_field(run::TABLE, 'userid', ['jobid' => $this->job->get('id')]));
        $this->assertEquals(0, $DB->count_records(provider::RECIPIENT_TABLE));
        $this->assertEquals((string) get_admin()->id, get_config('tool_capscheduler', 'recipients'));
        $this->assertEquals(1, $DB->get_field(job::TABLE, 'enabled', ['id' => $this->job->get('id')]));
        $this->assertEquals(1, $DB->count_records(run::TABLE));
    }

    /**
     * Deleting the data of several users only anonymises these users; only the system context is handled.
     */
    public function test_delete_data_for_users(): void {
        $course = $this->getDataGenerator()->create_course();
        $userids = [$this->editor->id, $this->recipient->id];
        $context = \context_course::instance($course->id);
        provider::delete_data_for_users(new approved_userlist($context, 'tool_capscheduler', $userids));
        $this->assertTrue($this->has_data($this->editor));
        $this->assertTrue($this->has_data($this->recipient));

        provider::delete_data_for_users(new approved_userlist(context_system::instance(), 'tool_capscheduler', $userids));
        $this->assertFalse($this->has_data($this->editor));
        $this->assertFalse($this->has_data($this->recipient));
        $this->assertTrue($this->has_data($this->starter));
        $this->assertTrue($this->has_data($this->global));
    }
}
