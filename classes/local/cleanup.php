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

/**
 * Clean-up of the plugin: targets deleted in Moodle and old change details.
 *
 * Deleted targets ({@see self::target_deleted()}): called by the observer of
 * the plugin ({@see \tool_capscheduler\observer}) when a course category or
 * course is deleted. Only jobs that are not archived are concerned; archived
 * jobs keep their targets as they are.
 *
 * - By default nothing is deleted in the plugin: the target stays in the
 *   jobs and is skipped with a warning when they run.
 * - With the setting "Clean up deleted targets automatically", the target is
 *   removed from the jobs right away. A job without any target left is
 *   deactivated, as every run would be aborted otherwise.
 *
 * In both cases the recipients get a notification with the affected jobs.
 *
 * Change details ({@see self::purge_details()}): called every night by the
 * scheduled task {@see \tool_capscheduler\task\daily_cleanup}. The single
 * changes of runs older than the retention period are deleted; the runs
 * stay with the number of their changes.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup {
    /** @var int Number of runs whose changes are deleted together, in one transaction. */
    const PURGE_BATCH = 100;

    // ----------------------------------------------------------------------------------------------------------------
    // Deleted targets.

    /**
     * Handle a deleted course category or course.
     *
     * @param int $contextid ID of the context of the deleted course category or course.
     * @param string $name Name of the deleted course category or course, for the notification.
     * @return stdClass[] Affected jobs with id, name and whether they were deactivated; empty if there are none.
     */
    public static function target_deleted(int $contextid, string $name): array {
        global $DB;

        $sql = 'SELECT t.id AS targetid, j.id AS jobid, j.name, j.enabled
                  FROM {' . target::TABLE . '} t
                  JOIN {' . job::TABLE . '} j ON j.id = t.jobid
                 WHERE t.contextid = ? AND j.archived = 0
              ORDER BY j.name';
        $rows = $DB->get_records_sql($sql, [$contextid]);
        if (!$rows) {
            return [];
        }

        // Targets are removed directly in the database: removing them in the plugin would deactivate every job,
        // but a job that still has other targets should go on running.
        $cleanup = (bool) get_config('tool_capscheduler', 'autocleanup');
        $jobs = [];
        foreach ($rows as $row) {
            $job = (object) ['id' => (int) $row->jobid, 'name' => $row->name, 'deactivated' => false];
            if ($cleanup) {
                $DB->delete_records(target::TABLE, ['id' => $row->targetid]);
                if (!$DB->record_exists(target::TABLE, ['jobid' => $row->jobid]) && $row->enabled) {
                    job::deactivate((int) $row->jobid);
                    $job->deactivated = true;
                }
            }
            $jobs[] = $job;
        }

        // Only the data is queued; the text is built in the language of each recipient, see build_message().
        // Every recipient only gets the jobs he or she is a recipient of.
        $data = (object) ['name' => $name, 'jobs' => $jobs, 'cleaned' => $cleanup];
        notifier::send('targetdeleted', $data, array_map(fn(stdClass $job): int => $job->id, $jobs));
        return $jobs;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Notification.

    /**
     * Build the notification about a deleted target, in the current language.
     *
     * Called by {@see notifier::deliver()} for every recipient, in the
     * language of the recipient.
     *
     * @param stdClass $data Data given to {@see notifier::send()}: name of the deleted course category or
     *     course (name), the affected jobs with id, name and deactivated (jobs), and whether the target was
     *     removed from them (cleaned). Added by the notifier: the IDs of the jobs the recipient is a
     *     recipient of (jobids); only these jobs are listed.
     * @return stdClass Subject (plain text), html and url of the notification.
     */
    public static function build_message(stdClass $data): stdClass {
        $jobs = $data->jobs;
        if (!empty($data->jobids)) {
            $jobs = array_filter($jobs, fn(stdClass $job): bool => in_array((int) $job->id, $data->jobids));
        }

        $items = [];
        foreach ($jobs as $job) {
            $url = new moodle_url('/admin/tool/capscheduler/targets.php', ['jobid' => $job->id]);
            $item = html_writer::link($url, format_string($job->name));
            if (!empty($job->deactivated)) {
                $item .= ' ' . get_string('message_targetdeleted_deactivated', 'tool_capscheduler');
            }
            $items[] = $item;
        }

        $key = empty($data->cleaned) ? 'message_targetdeleted_kept' : 'message_targetdeleted_cleaned';
        $html = html_writer::tag('p', get_string($key, 'tool_capscheduler', s($data->name))) . html_writer::alist($items);
        return (object) [
            'subject' => get_string('message_targetdeleted_subject', 'tool_capscheduler', $data->name),
            'html' => $html,
            'url' => new moodle_url('/admin/tool/capscheduler/index.php'),
        ];
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Change details.

    /**
     * Delete the single changes of runs older than the retention period.
     *
     * The period is the setting "Keep change details for", counted from the
     * end of a run; 0 means unlimited. Runs that are still running are never
     * touched. The runs stay with the number of their changes and are marked
     * (detailspurged): the history shows a note instead of the changes, and
     * they can no longer be undone. Runs without changes, e.g. missed runs,
     * are left as they are, so their history still says that nothing was
     * changed.
     *
     * The runs are handled in batches of {@see self::PURGE_BATCH}, each in a
     * transaction, so a site with many changes does not get one huge query.
     *
     * @param int $now The current time.
     * @return int Number of runs whose changes were deleted.
     */
    public static function purge_details(int $now): int {
        global $DB;

        $days = (int) get_config('tool_capscheduler', 'retention');
        if ($days <= 0) {
            return 0;
        }

        $sql = 'SELECT r.id
                  FROM {' . run::TABLE . '} r
                 WHERE r.detailspurged = 0 AND r.status <> :running AND r.timefinished < :before
                       AND EXISTS (SELECT 1 FROM {' . change::TABLE . '} c WHERE c.runid = r.id)
              ORDER BY r.id';
        $params = ['running' => run::STATUS_RUNNING, 'before' => $now - $days * DAYSECS];

        $count = 0;
        // Every batch marks its runs, so the next query finds the next ones.
        while ($runs = $DB->get_records_sql($sql, $params, 0, self::PURGE_BATCH)) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($runs));
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records_select(change::TABLE, 'runid ' . $insql, $inparams);
            $DB->set_field_select(run::TABLE, 'detailspurged', 1, 'id ' . $insql, $inparams);
            $transaction->allow_commit();
            $count += count($runs);
        }
        return $count;
    }
}
