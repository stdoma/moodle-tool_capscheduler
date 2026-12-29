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

namespace tool_capscheduler\task;

use tool_capscheduler\local\notifier;

/**
 * Sends one notification of the plugin to one recipient.
 *
 * Queued by {@see notifier::send()}, one task per recipient. So sending runs
 * with the cron and not in the action that caused the notification, e.g.
 * deleting a course category: a problem with sending, like a missing mail
 * server, cannot disturb that action. If sending fails with an exception,
 * Moodle runs the task again later. A recipient who can no longer be
 * notified when the task runs is skipped, see {@see notifier::is_eligible()}.
 *
 * Custom data: userid, name (message type) and data (content of the
 * notification, see {@see notifier::send()}).
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_notification extends \core\task\adhoc_task {
    /**
     * Send the notification to the recipient.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $user = \core_user::get_user((int) $data->userid);
        if (!$user || !notifier::is_eligible($user)) {
            return;
        }
        notifier::deliver($user, $data->name, $data->data);
    }
}
