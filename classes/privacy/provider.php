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

use context;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\holiday;
use tool_capscheduler\local\job;
use tool_capscheduler\local\pattern;
use tool_capscheduler\local\reverse;
use tool_capscheduler\local\rule;
use tool_capscheduler\local\run;
use tool_capscheduler\local\target;

/**
 * Privacy provider of the capability scheduler.
 *
 * All data of the plugin is in the system context. Personal data are:
 * - who last changed a record (usermodified in folders, jobs, targets,
 *   patterns, rules, runs, entries of reverse jobs and holidays),
 * - who started a run (userid of a run),
 * - who gets the notifications of a job in addition to or instead of the
 *   global recipients (recipients table), and the global recipients in the
 *   settings of the plugin.
 *
 * Nothing that belongs to the configuration is deleted, as jobs, their
 * history and the permissions they set must stay traceable. Instead:
 * - usermodified is set to 0 and the user of a run is removed (anonymised),
 * - the user is removed from the additional recipients of the jobs, without
 *   deactivating the jobs, and from the global recipients. Jobs without
 *   recipients left fall back to the defaults of the plugin.
 * Deleting all data of the system context does the same for all users.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string Table of the additional recipients of the jobs. */
    const RECIPIENT_TABLE = 'tool_capscheduler_recipient';

    /** @var array Tables with the field usermodified, with the fields exported for the records a user changed last. */
    const MODIFIED = [
        folder::TABLE => ['name'],
        job::TABLE => ['name'],
        target::TABLE => ['jobid', 'contextid'],
        pattern::TABLE => ['jobid', 'field', 'pattern'],
        rule::TABLE => ['jobid', 'roleid', 'capability', 'permission'],
        run::TABLE => ['jobid', 'jobname', 'timestarted'],
        reverse::TABLE => ['jobid', 'contextid', 'roleid', 'capability', 'permission'],
        holiday::TABLE => ['day', 'name'],
    ];

    // ----------------------------------------------------------------------------------------------------------------
    // Metadata.

    /**
     * Describe the personal data stored by the plugin.
     *
     * @param collection $collection The collection to add to.
     * @return collection The collection.
     */
    public static function get_metadata(collection $collection): collection {
        foreach (self::MODIFIED as $table => $fields) {
            $map = [];
            foreach ($fields as $field) {
                $map[$field] = 'privacy:metadata:field_' . $field;
            }
            $map['timemodified'] = 'privacy:metadata:field_timemodified';
            $map['usermodified'] = 'privacy:metadata:field_usermodified';
            if ($table === run::TABLE) {
                $map['userid'] = 'privacy:metadata:field_runuserid';
            }
            $collection->add_database_table($table, $map, 'privacy:metadata:' . $table);
        }
        $collection->add_database_table(self::RECIPIENT_TABLE, [
            'jobid' => 'privacy:metadata:field_jobid',
            'userid' => 'privacy:metadata:field_recipient',
        ], 'privacy:metadata:' . self::RECIPIENT_TABLE);
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Contexts and users.

    /**
     * Get the contexts with data of a user: the system context, if the user appears anywhere.
     *
     * @param int $userid The user.
     * @return contextlist The contexts.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::has_data($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Get the users with data in a context: everyone who changed, started or receives something.
     *
     * @param userlist $userlist The list to add to; only the system context has data.
     */
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        foreach (array_keys(self::MODIFIED) as $table) {
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {{$table}} WHERE usermodified <> 0", []);
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . run::TABLE . '} WHERE userid IS NOT NULL', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::RECIPIENT_TABLE . '}', []);
        $userlist->add_users(self::get_global_recipients());
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Export.

    /**
     * Export the data of a user: notifications received, runs started and records changed last.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        if (!self::contains_system_context($contextlist->get_contextids())) {
            return;
        }
        $userid = (int) $contextlist->get_user()->id;
        $context = context_system::instance();
        $path = [get_string('pluginname', 'tool_capscheduler')];

        $recipients = self::export_recipients($userid);
        if ($recipients) {
            writer::with_context($context)->export_data(
                array_merge($path, [get_string('privacy:path:recipients', 'tool_capscheduler')]),
                (object) $recipients
            );
        }
        $runs = self::export_runs($userid);
        if ($runs) {
            writer::with_context($context)->export_data(
                array_merge($path, [get_string('privacy:path:runs', 'tool_capscheduler')]),
                (object) ['runs' => $runs]
            );
        }
        $modified = self::export_modified($userid);
        if ($modified) {
            writer::with_context($context)->export_data(
                array_merge($path, [get_string('privacy:path:modified', 'tool_capscheduler')]),
                (object) $modified
            );
        }
    }

    /**
     * Get whether the user is a global recipient, and the jobs the user is an additional recipient of.
     *
     * @param int $userid The user.
     * @return array Data to export, empty if the user receives nothing.
     */
    private static function export_recipients(int $userid): array {
        global $DB;

        $sql = 'SELECT j.id, j.name
                  FROM {' . self::RECIPIENT_TABLE . '} r
                  JOIN {' . job::TABLE . '} j ON j.id = r.jobid
                 WHERE r.userid = ?
              ORDER BY j.name, j.id';
        $jobs = [];
        foreach ($DB->get_records_sql($sql, [$userid]) as $job) {
            $jobs[] = ['id' => $job->id, 'name' => format_string($job->name)];
        }
        $global = in_array($userid, self::get_global_recipients(), true);
        if (!$jobs && !$global) {
            return [];
        }
        return ['globalrecipient' => transform::yesno($global), 'jobs' => $jobs];
    }

    /**
     * Get the runs the user started.
     *
     * @param int $userid The user.
     * @return array Runs to export.
     */
    private static function export_runs(int $userid): array {
        $runs = [];
        foreach (run::get_records(['userid' => $userid], 'timestarted') as $run) {
            $runs[] = [
                'id' => $run->get('id'),
                'job' => format_string($run->get('jobname')),
                'origin' => run::get_origin_name((int) $run->get('origin')),
                'status' => $run->get_status_name(),
                'timestarted' => transform::datetime($run->get('timestarted')),
                'timefinished' => $run->get('timefinished') ? transform::datetime($run->get('timefinished')) : null,
            ];
        }
        return $runs;
    }

    /**
     * Get the records the user changed last, per table.
     *
     * @param int $userid The user.
     * @return array Records to export, keyed by the name of the table without the prefix of the plugin.
     */
    private static function export_modified(int $userid): array {
        global $DB;

        $modified = [];
        foreach (self::MODIFIED as $table => $fields) {
            $select = implode(', ', array_merge(['id'], $fields, ['timemodified']));
            $records = $DB->get_records($table, ['usermodified' => $userid], 'id', $select);
            if (!$records) {
                continue;
            }
            $items = [];
            foreach ($records as $record) {
                $item = (array) $record;
                $item['timemodified'] = transform::datetime($record->timemodified);
                if (isset($item['timestarted'])) {
                    $item['timestarted'] = transform::datetime($record->timestarted);
                }
                $items[] = $item;
            }
            $modified[substr($table, strlen('tool_capscheduler_'))] = $items;
        }
        return $modified;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Deletion (anonymisation).

    /**
     * Remove the personal data of all users in a context: anonymise all records and remove all recipients.
     *
     * @param context $context The context; only the system context has data.
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        if (!$context instanceof context_system) {
            return;
        }
        self::anonymise(null);
    }

    /**
     * Remove the personal data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (!self::contains_system_context($contextlist->get_contextids())) {
            return;
        }
        self::anonymise([(int) $contextlist->get_user()->id]);
    }

    /**
     * Remove the personal data of several users in a context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if (!$userlist->get_context() instanceof context_system || !$userlist->get_userids()) {
            return;
        }
        self::anonymise(array_map('intval', $userlist->get_userids()));
    }

    /**
     * Anonymise users: no longer the last to change records or the user of runs, and no longer recipients.
     *
     * The records are changed in the database directly, not through their
     * persistents: this changes neither timemodified nor usermodified, and the
     * jobs are not deactivated, as their configuration does not change.
     *
     * @param int[]|null $userids The users, or null for all users.
     */
    private static function anonymise(?array $userids): void {
        global $DB;

        if ($userids === null) {
            $insql = '<> 0';
            $params = [];
        } else {
            [$insql, $params] = $DB->get_in_or_equal($userids);
        }

        foreach (array_keys(self::MODIFIED) as $table) {
            $DB->set_field_select($table, 'usermodified', 0, "usermodified $insql", $params);
        }
        $DB->set_field_select(run::TABLE, 'userid', null, $userids === null ? 'userid IS NOT NULL' : "userid $insql", $params);
        if ($userids === null) {
            $DB->delete_records(self::RECIPIENT_TABLE);
        } else {
            $DB->delete_records_select(self::RECIPIENT_TABLE, "userid $insql", $params);
        }

        // Global recipients in the settings; none left means all site administrators, as before.
        $global = self::get_global_recipients();
        $remaining = $userids === null ? [] : array_values(array_diff($global, $userids));
        if ($remaining !== $global) {
            set_config('recipients', implode(',', $remaining), 'tool_capscheduler');
        }
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Check whether a user appears anywhere in the data of the plugin.
     *
     * @param int $userid The user.
     * @return bool True if there is data of the user.
     */
    private static function has_data(int $userid): bool {
        global $DB;

        foreach (array_keys(self::MODIFIED) as $table) {
            if ($DB->record_exists($table, ['usermodified' => $userid])) {
                return true;
            }
        }
        return $DB->record_exists(run::TABLE, ['userid' => $userid])
            || $DB->record_exists(self::RECIPIENT_TABLE, ['userid' => $userid])
            || in_array($userid, self::get_global_recipients(), true);
    }

    /**
     * Get the global recipients from the settings of the plugin.
     *
     * @return int[] IDs of the users.
     */
    private static function get_global_recipients(): array {
        $value = (string) get_config('tool_capscheduler', 'recipients');
        return array_values(array_map('intval', array_filter(explode(',', $value))));
    }

    /**
     * Check whether a list of context IDs contains the system context.
     *
     * @param int[] $contextids The context IDs.
     * @return bool True if the system context is in the list.
     */
    private static function contains_system_context(array $contextids): bool {
        // SYSCONTEXTID comes from the database record and may be a string, depending on the database driver.
        return in_array((int) SYSCONTEXTID, array_map('intval', $contextids), true);
    }
}
