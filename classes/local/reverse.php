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

use context;
use core\persistent;
use html_writer;
use lang_string;
use moodle_url;
use stdClass;

/**
 * Entry of a reverse job: one permission to restore in a context for a role and capability.
 *
 * A reverse job restores the permissions that were in place before a run of
 * another job (the original). It is created automatically after the first
 * successful run of the original if its option "Create reverse job" is set
 * ({@see self::create_for_run()}); the option is then switched off, until it
 * is set again.
 *
 * The permissions before a run can differ from target to target, so a
 * reverse job cannot have targets and rules like a normal job, where every
 * rule applies to every target. Instead it has one entry per context, role
 * and capability that the run changed: the permission before the run
 * (permission) and the permission the original set (expected). Entries can
 * be removed, but not added. Apart from that, a reverse job is a normal job
 * with its own schedule, pre-warnings, recipients and history.
 *
 * When the reverse job runs, an entry is only restored if the context still
 * has the permission the original set; if it was changed in the meantime,
 * the entry is skipped with a note ({@see executor}, {@see precheck}).
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reverse extends persistent {
    /** @var string Database table of the entries of reverse jobs. */
    const TABLE = 'tool_capscheduler_reverse';

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of an entry.
     *
     * @return array Property definitions for the persistent.
     */
    protected static function define_properties() {
        return [
            // The reverse job.
            'jobid' => [
                'type' => PARAM_INT,
            ],
            'contextid' => [
                'type' => PARAM_INT,
            ],
            'roleid' => [
                'type' => PARAM_INT,
            ],
            'capability' => [
                'type' => PARAM_CAPABILITY,
            ],
            // Permission to restore; CAP_INHERIT removes the override.
            'permission' => [
                'type' => PARAM_INT,
                'choices' => [CAP_INHERIT, CAP_ALLOW, CAP_PREVENT, CAP_PROHIBIT],
            ],
            // Permission the original set. Only if the context still has it, the entry is restored.
            'expected' => [
                'type' => PARAM_INT,
                'choices' => [CAP_INHERIT, CAP_ALLOW, CAP_PREVENT, CAP_PROHIBIT],
            ],
        ];
    }

    /**
     * Validate the job: it must exist, be a reverse job and not be archived.
     *
     * @param int $value ID of the job.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_jobid($value) {
        global $DB;

        $job = $DB->get_record(job::TABLE, ['id' => $value], 'id, reverseofjobid, archived');
        if (!$job || $job->reverseofjobid === null) {
            return new lang_string('error_jobinvalid', 'tool_capscheduler');
        }
        if (!empty($job->archived)) {
            return new lang_string('error_jobarchived', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Hooks of persistent.

    /**
     * Hook called by persistent after an entry was deleted: deactivates the reverse job, its content has changed.
     *
     * @param bool $result Whether the entry was deleted.
     */
    protected function after_delete($result) {
        if ($result) {
            job::deactivate($this->get('jobid'));
        }
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Context of the entry.

    /**
     * Get the context of the entry.
     *
     * @return context|null The context, or null if the course category or course was deleted in Moodle.
     */
    public function get_context(): ?context {
        return context::instance_by_id($this->get('contextid'), IGNORE_MISSING) ?: null;
    }

    /**
     * Get the name of the course category or course, as in the target list of a normal job.
     *
     * @return string The name, or a note that it was deleted.
     */
    public function get_display_name(): string {
        return $this->as_target()->get_display_name();
    }

    /**
     * Get a label of the entry for lists and confirmations: course category or course, role and capability.
     *
     * @param string[] $roles Names of the roles, keyed by role ID, see role_get_names().
     * @return string Plain text label.
     */
    public function get_label(array $roles): string {
        $role = $roles[$this->get('roleid')] ?? get_string('precheck_rolename_missing', 'tool_capscheduler', $this->get('roleid'));
        return $this->get_display_name() . ' – ' . $role . ': ' . $this->get('capability');
    }

    /**
     * Get the entry as target, for the checks of the precheck. The target is not saved.
     *
     * @return target Target with the job and context of the entry.
     */
    public function as_target(): target {
        return new target(0, (object) ['jobid' => $this->get('jobid'), 'contextid' => $this->get('contextid')]);
    }

    /**
     * Get the entry as rule, for the checks of the precheck. The rule is not saved.
     *
     * @return rule Rule with the role, capability and permission to restore.
     */
    public function as_rule(): rule {
        return new rule(0, (object) [
            'jobid' => $this->get('jobid'),
            'roleid' => $this->get('roleid'),
            'capability' => $this->get('capability'),
            'permission' => $this->get('permission'),
        ]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Creating reverse jobs.

    /**
     * Create the reverse job after a successful run, if the job asks for it.
     *
     * Called by {@see executor::run()}. Nothing happens for reverse jobs, for
     * undo runs and if the option of the job is not set.
     *
     * @param job $job The job that ran.
     * @param run $run The successful run.
     * @return job|null The new reverse job, or null if none was created.
     */
    public static function create_if_requested(job $job, run $run): ?job {
        global $DB;

        if ($job->is_reverse() || (int) $run->get('origin') === run::ORIGIN_UNDO) {
            return null;
        }
        // Read from the database: the option may have been switched off by an earlier run in the meantime.
        if (!$DB->get_field(job::TABLE, 'createreverse', ['id' => $job->get('id')])) {
            return null;
        }
        return self::create_for_run($job, $run);
    }

    /**
     * Create an inactive reverse job from the changes of a run.
     *
     * The reverse job gets an entry for every change of the run. It takes
     * the target level, folder, maximum delay, pre-warning setting and
     * recipients of the original, but no schedule: it is planned and
     * activated by hand. Afterwards the option "Create reverse job" of the
     * original is switched off, directly in the database, so the original
     * stays active. The recipients of the original are notified.
     *
     * If the run changed nothing, there is nothing to restore: no reverse job
     * is created and the option stays set for the next run.
     *
     * @param job $original The job that ran.
     * @param run $run The successful run.
     * @return job|null The new reverse job, or null if the run changed nothing.
     */
    public static function create_for_run(job $original, run $run): ?job {
        global $DB;

        $changes = array_filter(
            change::get_for_run($run->get('id')),
            fn(stdClass $change): bool => (int) $change->result === change::RESULT_CHANGED
        );
        if (!$changes) {
            return null;
        }

        $date = userdate($run->get('timestarted'), get_string('strftimedatefullshort', 'langconfig'));
        $name = get_string('reverse_jobname', 'tool_capscheduler', (object) [
            'name' => $original->get('name'),
            'date' => $date,
        ]);
        $description = get_string('reverse_jobdescription', 'tool_capscheduler', (object) [
            'name' => s($original->get('name')),
            'date' => userdate($run->get('timestarted')),
        ]);

        $transaction = $DB->start_delegated_transaction();
        $reverse = new job(0, (object) [
            'name' => \core_text::substr($name, 0, 255),
            'description' => $description,
            'descriptionformat' => FORMAT_HTML,
            'folderid' => $original->get('folderid'),
            'targetlevel' => $original->get('targetlevel'),
            'scheduletype' => job::SCHEDULE_NONE,
            'maxdelay' => $original->get('maxdelay'),
            'warnmode' => $original->get('warnmode'),
            'recipientmode' => $original->get('recipientmode'),
            'reverseofjobid' => $original->get('id'),
        ]);
        $reverse->create();
        foreach ($changes as $change) {
            (new self(0, (object) [
                'jobid' => $reverse->get('id'),
                'contextid' => $change->contextid,
                'roleid' => $change->roleid,
                'capability' => $change->capability,
                'permission' => $change->oldpermission,
                'expected' => $change->newpermission,
            ]))->create();
        }
        $recipients = $original->get_recipient_ids();
        if ($recipients) {
            $reverse->set_recipients($recipients);
        }
        $DB->set_field(job::TABLE, 'createreverse', 0, ['id' => $original->get('id')]);
        $transaction->allow_commit();

        notifier::send('reversecreated', (object) [
            'originalid' => (int) $original->get('id'),
            'originalname' => $original->get('name'),
            'reverseid' => (int) $reverse->get('id'),
            'reversename' => $reverse->get('name'),
            'count' => count($changes),
        ], [$original->get('id')]);

        return new job($reverse->get('id'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Removing entries.

    /**
     * Remove several entries of a reverse job at once. The reverse job is deactivated.
     *
     * @param int $jobid ID of the reverse job.
     * @param int[] $ids IDs of the entries; IDs of other jobs or that do not exist are ignored.
     * @return int Number of entries removed.
     */
    public static function delete_from_job(int $jobid, array $ids): int {
        $count = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $entry = self::get_record(['id' => $id, 'jobid' => $jobid]);
            if ($entry) {
                $entry->delete();
                $count++;
            }
        }
        return $count;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Message.

    /**
     * Build the text of the notification about a new reverse job, in the current language.
     *
     * Called by {@see notifier::deliver()}.
     *
     * @param stdClass $data Data given to {@see notifier::send()} by {@see self::create_for_run()}.
     * @return stdClass Subject (plain text), html and url of the notification.
     */
    public static function build_message(stdClass $data): stdClass {
        $reverseurl = new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $data->reverseid]);
        $a = (object) [
            'original' => html_writer::link(
                new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $data->originalid]),
                format_string($data->originalname)
            ),
            'reverse' => html_writer::link($reverseurl, format_string($data->reversename)),
            'count' => $data->count,
        ];
        $entries = html_writer::link(
            new moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $data->reverseid]),
            get_string('reverse_entries', 'tool_capscheduler')
        );
        return (object) [
            'subject' => get_string('message_reversecreated_subject', 'tool_capscheduler', $data->originalname),
            'html' => html_writer::tag('p', get_string('message_reversecreated', 'tool_capscheduler', $a)) .
                html_writer::tag('p', $entries),
            'url' => $reverseurl,
        ];
    }
}
