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

use html_writer;
use moodle_url;
use stdClass;
use tool_capscheduler\task\send_notification;

/**
 * Sends the notifications of the plugin as Moodle messages.
 *
 * Recipients:
 * - Global: the site administrators selected in the setting "Notification
 *   recipients"; if none is selected, all site administrators.
 * - Per job: users selected in the settings of the job, in addition to the
 *   global recipients or instead of them (job::RECIPIENTS_*). Only users
 *   with the capability tool/capscheduler:view in the system context can
 *   be selected. If a selected user no longer exists or lost the capability,
 *   the user is skipped; if no recipient of the job is left, the global
 *   recipients are notified instead, so no notification gets lost. The
 *   notification then says that the recipients of the job need to be checked.
 *
 * How a message arrives (popup, email, ...) depends on the message
 * preferences of each recipient. The message types are defined in
 * db/messages.php.
 *
 * Notifications are not sent at once but queued as one task per recipient
 * ({@see send_notification}), sent with the next cron run. So a problem with
 * sending cannot disturb the action that caused the notification. The text
 * is built only then, in the language of the recipient.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    // ----------------------------------------------------------------------------------------------------------------
    // Recipients.

    /**
     * Get the recipients of the notifications, globally or about a job.
     *
     * Global recipients are site administrators only; a selected user who is
     * no site administrator anymore is left out. For a job, its recipient
     * mode decides whether its own recipients are added to the global ones or
     * replace them; see the class description for users who are no longer
     * available.
     *
     * @param int $jobid ID of the job the notification is about; 0 for the global recipients.
     * @return stdClass[] Users, keyed by ID.
     */
    public static function get_recipients(int $jobid = 0): array {
        global $DB;

        $admins = get_admins();
        $ids = array_filter(explode(',', (string) get_config('tool_capscheduler', 'recipients')));
        $global = array_intersect_key($admins, array_flip($ids)) ?: $admins;
        if (!$jobid) {
            return $global;
        }

        $mode = (int) $DB->get_field(job::TABLE, 'recipientmode', ['id' => $jobid]);
        if ($mode === job::RECIPIENTS_GLOBAL) {
            return $global;
        }
        $selected = array_intersect_key(self::get_eligible_users(), array_flip(self::get_selected_ids($jobid)));
        if ($mode === job::RECIPIENTS_ADD) {
            return $global + $selected;
        }
        return $selected ?: $global;
    }

    /**
     * Check whether all site administrators are the global recipients.
     *
     * This is the case if no user is selected in the setting "Notification
     * recipients", or none of the selected users is a site administrator
     * anymore.
     *
     * @return bool True if all site administrators are notified by default.
     */
    public static function uses_all_admins(): bool {
        $ids = array_filter(explode(',', (string) get_config('tool_capscheduler', 'recipients')));
        return !array_intersect_key(get_admins(), array_flip($ids));
    }

    /**
     * Get the users who can be selected as recipients of a job.
     *
     * These are the site administrators and all users with the capability
     * tool/capscheduler:view in the system context, without suspended users.
     * The capability is given by a role assignment in the system context.
     *
     * @return stdClass[] Users, keyed by ID, sorted by full name.
     */
    public static function get_eligible_users(): array {
        $users = get_admins() + get_users_by_capability(\context_system::instance(), access::CAPABILITY_VIEW);
        $users = array_filter($users, fn(stdClass $user): bool => empty($user->suspended) && empty($user->deleted));

        $names = array_map('fullname', $users);
        \core_collator::asort($names);
        return array_replace($names, $users);
    }

    /**
     * Check whether a user can be notified at all.
     *
     * The user must not be deleted or suspended and must be a site
     * administrator or have the capability tool/capscheduler:view in the
     * system context. Checked again when the notification is sent, as this
     * can change after it was queued.
     *
     * @param stdClass $user The user.
     * @return bool True if the user can be notified.
     */
    public static function is_eligible(stdClass $user): bool {
        if (!empty($user->deleted) || !empty($user->suspended)) {
            return false;
        }
        return access::can_view((int) $user->id);
    }

    /**
     * Get the selected recipients of a job who can no longer be notified.
     *
     * They no longer exist, are suspended or lost the capability. Only
     * relevant if the job uses its own recipients at all.
     *
     * @param int $jobid ID of the job.
     * @return int[] User IDs; empty if all selected recipients can be notified.
     */
    public static function get_invalid_recipients(int $jobid): array {
        global $DB;

        if ((int) $DB->get_field(job::TABLE, 'recipientmode', ['id' => $jobid]) === job::RECIPIENTS_GLOBAL) {
            return [];
        }
        return array_values(array_diff(self::get_selected_ids($jobid), array_keys(self::get_eligible_users())));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Sending.

    /**
     * Queue a notification for all recipients, one task per recipient.
     *
     * Only the data of the notification is queued, not its text: the text is
     * built when the task runs, in the language of each recipient
     * ({@see self::deliver()}).
     *
     * For a notification about jobs, the recipients of all these jobs are
     * notified. Each recipient gets the IDs of the jobs he or she is a
     * recipient of in $data->jobids, so a notification about several jobs
     * only names those; and in $data->invalidjobids the IDs of those jobs
     * whose recipients need to be checked.
     *
     * @param string $name Name of the message type, see db/messages.php.
     * @param stdClass $data Data of the notification, as expected by the builder of the type, see {@see self::build()}.
     * @param int[] $jobids IDs of the jobs the notification is about; empty for a notification to the global recipients.
     */
    public static function send(string $name, stdClass $data, array $jobids = []): void {
        $recipients = [];
        if (!$jobids) {
            foreach (self::get_recipients() as $user) {
                $recipients[$user->id] = ['jobids' => [], 'invalidjobids' => []];
            }
        }
        foreach (array_unique(array_map('intval', $jobids)) as $jobid) {
            $invalid = (bool) self::get_invalid_recipients($jobid);
            foreach (self::get_recipients($jobid) as $user) {
                $recipients[$user->id]['jobids'][] = $jobid;
                $recipients[$user->id]['invalidjobids'] = $recipients[$user->id]['invalidjobids'] ?? [];
                if ($invalid) {
                    $recipients[$user->id]['invalidjobids'][] = $jobid;
                }
            }
        }

        foreach ($recipients as $userid => $jobs) {
            $task = new send_notification();
            $task->set_custom_data([
                'userid' => $userid,
                'name' => $name,
                'data' => (object) array_merge((array) $data, $jobs),
            ]);
            \core\task\manager::queue_adhoc_task($task);
        }
    }

    /**
     * Send a notification to one recipient now. Called by the task {@see send_notification}.
     *
     * The text is built in the language of the recipient; afterwards the
     * language of the cron run is set back. Times are shown in the timezone
     * of the recipient, which is added to the data as timezone. If the
     * recipients of a job need to be checked, a note about it is added at
     * the end.
     *
     * @param stdClass $user The recipient.
     * @param string $name Name of the message type, see db/messages.php.
     * @param stdClass $data Data of the notification, see {@see self::send()}.
     */
    public static function deliver(stdClass $user, string $name, stdClass $data): void {
        global $CFG;

        $previous = force_current_language(!empty($user->lang) ? $user->lang : $CFG->lang);
        try {
            $data->timezone = \core_date::get_user_timezone($user);
            $content = self::build($name, $data);
            $html = $content->html . self::invalid_recipients_note($data->invalidjobids ?? []);

            $message = new \core\message\message();
            $message->component = 'tool_capscheduler';
            $message->name = $name;
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = $content->subject;
            $message->fullmessage = html_to_text($html);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = $html;
            $message->smallmessage = $content->subject;
            $message->notification = 1;
            $message->contexturl = $content->url->out(false);
            $message->contexturlname = get_string('jobs', 'tool_capscheduler');
            message_send($message);
        } finally {
            force_current_language($previous);
        }
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Build the text of a notification in the current language.
     *
     * Every message type has a builder in the class it belongs to. New
     * message types are added here.
     *
     * @param string $name Name of the message type, see db/messages.php.
     * @param stdClass $data Data of the notification, see {@see self::send()}.
     * @return stdClass Subject (plain text), html and url of the notification.
     * @throws \coding_exception If the message type is unknown.
     */
    private static function build(string $name, stdClass $data): stdClass {
        switch ($name) {
            case 'prewarning':
                return prewarning::build_message($data);
            case 'reversecreated':
                return reverse::build_message($data);
            case 'runproblem':
                return run_problem::build_message($data);
            case 'targetdeleted':
                return cleanup::build_message($data);
            default:
                throw new \coding_exception('Unknown notification: ' . $name);
        }
    }

    /**
     * Get the IDs of the users selected as recipients of a job, without any check.
     *
     * @param int $jobid ID of the job.
     * @return int[] User IDs.
     */
    private static function get_selected_ids(int $jobid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('tool_capscheduler_recipient', 'userid', 'jobid = ?', [$jobid]));
    }

    /**
     * Build the note that the recipients of jobs need to be checked, in the current language.
     *
     * @param int[] $jobids IDs of the jobs; jobs deleted in the meantime are left out.
     * @return string HTML of the note, one paragraph per job; empty if there are no jobs.
     */
    private static function invalid_recipients_note(array $jobids): string {
        $html = '';
        foreach ($jobids as $jobid) {
            $job = job::get_record(['id' => (int) $jobid]);
            if (!$job) {
                continue;
            }
            $link = html_writer::link(
                new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $job->get('id')]),
                format_string($job->get('name'))
            );
            $html .= html_writer::tag('p', get_string('message_invalidrecipients', 'tool_capscheduler', $link));
        }
        return $html;
    }
}
