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

/**
 * Admin menu entries and settings of the capability scheduler.
 *
 * The pages of the jobs and holidays are open to everyone with the capability
 * tool/capscheduler:view, so they are added for all users; what they may
 * change there is decided by {@see \tool_capscheduler\local\access}. The
 * settings are only for site administrators. They are grouped by topic:
 * execution, clean-up, notifications, log and display.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\local\page_helper;

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('tools', new admin_category(
    'tool_capscheduler',
    new lang_string('pluginname', 'tool_capscheduler')
));

// Job list page.
$ADMIN->add('tool_capscheduler', new admin_externalpage(
    'tool_capscheduler_jobs',
    new lang_string('jobs', 'tool_capscheduler'),
    new moodle_url('/admin/tool/capscheduler/index.php'),
    'tool/capscheduler:view'
));

// Upcoming runs of all jobs.
$ADMIN->add('tool_capscheduler', new admin_externalpage(
    'tool_capscheduler_upcoming',
    new lang_string('upcoming', 'tool_capscheduler'),
    new moodle_url('/admin/tool/capscheduler/upcoming.php'),
    'tool/capscheduler:view'
));

// Holidays: no pre-warnings are sent on these days.
$ADMIN->add('tool_capscheduler', new admin_externalpage(
    'tool_capscheduler_holidays',
    new lang_string('holidays', 'tool_capscheduler'),
    new moodle_url('/admin/tool/capscheduler/holidays.php'),
    'tool/capscheduler:view'
));

if ($hassiteconfig) {
    // Settings page, only for site administrators.
    $settings = new admin_settingpage(
        'tool_capscheduler_settings',
        new lang_string('settings', 'tool_capscheduler')
    );

    if ($ADMIN->fulltree) {
        // Only build the settings when the page is actually displayed or saved.

        // Execution. The description shows how often the scheduled task runs.
        $settings->add(new admin_setting_heading(
            'tool_capscheduler/heading_execution',
            new lang_string('setting_heading_execution', 'tool_capscheduler'),
            get_string('setting_heading_execution_desc', 'tool_capscheduler') . page_helper::task_info()
        ));

        // Maximum delay of a scheduled run (default 4 hours). Jobs that cannot run with it are listed below.
        $settings->add(new admin_setting_configduration(
            'tool_capscheduler/maxdelay',
            new lang_string('setting_maxdelay', 'tool_capscheduler'),
            get_string('setting_maxdelay_desc', 'tool_capscheduler') . page_helper::short_maxdelay_notice(),
            4 * HOURSECS,
            HOURSECS
        ));

        // Deactivate a job after this number of failed or aborted scheduled runs in a row (default 3, 0 = never).
        $settings->add(new admin_setting_configtext(
            'tool_capscheduler/failurelimit',
            new lang_string('setting_failurelimit', 'tool_capscheduler'),
            new lang_string('setting_failurelimit_desc', 'tool_capscheduler'),
            3,
            PARAM_INT,
            5
        ));

        // Clean-up.
        $settings->add(new admin_setting_heading(
            'tool_capscheduler/heading_cleanup',
            new lang_string('setting_heading_cleanup', 'tool_capscheduler'),
            new lang_string('setting_heading_cleanup_desc', 'tool_capscheduler')
        ));

        // Remove targets that were deleted in Moodle from the jobs automatically (default off).
        $settings->add(new admin_setting_configcheckbox(
            'tool_capscheduler/autocleanup',
            new lang_string('setting_autocleanup', 'tool_capscheduler'),
            new lang_string('setting_autocleanup_desc', 'tool_capscheduler'),
            0
        ));

        // Notifications.
        $settings->add(new admin_setting_heading(
            'tool_capscheduler/heading_notifications',
            new lang_string('setting_heading_notifications', 'tool_capscheduler'),
            new lang_string('setting_heading_notifications_desc', 'tool_capscheduler')
        ));

        // Notification recipients: selection of site admins. None selected = all site admins.
        $admins = [];
        foreach (get_admins() as $admin) {
            $admins[$admin->id] = fullname($admin) . ' (' . $admin->email . ')';
        }
        $settings->add(new admin_setting_configmultiselect(
            'tool_capscheduler/recipients',
            new lang_string('setting_recipients', 'tool_capscheduler'),
            new lang_string('setting_recipients_desc', 'tool_capscheduler'),
            [],
            $admins
        ));

        // Send pre-warnings before a run.
        $settings->add(new admin_setting_configcheckbox(
            'tool_capscheduler/prewarning',
            new lang_string('setting_prewarning', 'tool_capscheduler'),
            new lang_string('setting_prewarning_desc', 'tool_capscheduler'),
            1
        ));

        // Lead time of the pre-warning (default 24 hours).
        $settings->add(new admin_setting_configduration(
            'tool_capscheduler/prewarninglead',
            new lang_string('setting_prewarninglead', 'tool_capscheduler'),
            new lang_string('setting_prewarninglead_desc', 'tool_capscheduler'),
            DAYSECS,
            HOURSECS
        ));

        // Log.
        $settings->add(new admin_setting_heading(
            'tool_capscheduler/heading_log',
            new lang_string('setting_heading_log', 'tool_capscheduler'),
            new lang_string('setting_heading_log_desc', 'tool_capscheduler')
        ));

        // Retention of change details. A fixed list of options enforces the minimum of 30 days.
        $retentionoptions = [0 => new lang_string('setting_retention_unlimited', 'tool_capscheduler')];
        foreach ([30, 60, 90, 180, 365, 730, 1095] as $days) {
            $retentionoptions[$days] = new lang_string('numdays', 'core', $days);
        }
        $settings->add(new admin_setting_configselect(
            'tool_capscheduler/retention',
            new lang_string('setting_retention', 'tool_capscheduler'),
            new lang_string('setting_retention_desc', 'tool_capscheduler'),
            365,
            $retentionoptions
        ));

        // Display.
        $settings->add(new admin_setting_heading(
            'tool_capscheduler/heading_display',
            new lang_string('setting_heading_display', 'tool_capscheduler'),
            new lang_string('setting_heading_display_desc', 'tool_capscheduler')
        ));

        // Rows in expanded details, e.g. the changes of a run in the history (0 = all).
        $settings->add(new admin_setting_configselect(
            'tool_capscheduler/detailrows',
            new lang_string('setting_detailrows', 'tool_capscheduler'),
            new lang_string('setting_detailrows_desc', 'tool_capscheduler'),
            50,
            [10 => '10', 25 => '25', 50 => '50', 0 => new lang_string('all')]
        ));

        // Uninstall: the permissions set by the jobs stay. Moodle offers no place for this note on its uninstall page.
        $settings->add(new admin_setting_heading(
            'tool_capscheduler/heading_uninstall',
            new lang_string('setting_heading_uninstall', 'tool_capscheduler'),
            new lang_string('setting_heading_uninstall_desc', 'tool_capscheduler')
        ));
    }

    $ADMIN->add('tool_capscheduler', $settings);
}
