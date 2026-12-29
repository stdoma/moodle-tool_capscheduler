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
 * Problems with runs: notifications and automatic deactivation of a job.
 *
 * Failed and aborted runs are reported when they are finished
 * ({@see run::finish()}), whatever started them: the schedule, a user or an
 * undo, and also runs that were interrupted and marked as failed by the
 * scheduled task. Missed runs are reported by the scheduled task, one
 * notification per job and task run ({@see scheduler::run_job()}).
 * Successful runs are not reported.
 *
 * If a job fails or is aborted several times in a row when it runs by its
 * schedule, it is deactivated, so it does not keep failing (setting
 * "failurelimit", 0 = never). Missed runs and runs started by hand neither
 * count nor reset the counter; a successful run by the schedule resets it.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_problem {
    // ----------------------------------------------------------------------------------------------------------------
    // Failed and aborted runs.

    /**
     * Handle a finished run: deactivate the job if needed and report a failed or aborted run.
     *
     * Called by {@see run::finish()}. If the job is deactivated, a note is
     * added to the message of the run.
     *
     * @param run $run The finished run.
     */
    public static function handle_finished(run $run): void {
        $status = (int) $run->get('status');
        if ($status !== run::STATUS_FAILED && $status !== run::STATUS_ABORTED) {
            return;
        }

        $failures = self::deactivate_if_failing($run);
        if ($failures) {
            $note = get_string('run_message_deactivated', 'tool_capscheduler', $failures);
            $run->set('message', trim($run->get('message') . "\n" . $note));
            $run->update();
        }

        $job = job::get_record(['id' => $run->get('jobid')]);
        if (!$job) {
            return;
        }
        notifier::send('runproblem', (object) [
            'jobid' => (int) $job->get('id'),
            'name' => $job->get('name'),
            'runid' => (int) $run->get('id'),
            'status' => $status,
            'origin' => (int) $run->get('origin'),
            'timescheduled' => $run->get('timescheduled') === null ? null : (int) $run->get('timescheduled'),
            'timestarted' => (int) $run->get('timestarted'),
            'message' => (string) $run->get('message'),
            'deactivated' => $failures,
        ], [$job->get('id')]);
    }

    /**
     * Deactivate the job of a run by the schedule if its last runs by the schedule all failed or were aborted.
     *
     * @param run $run The finished run.
     * @return int Number of failures in a row that led to the deactivation; 0 if the job was not deactivated.
     */
    public static function deactivate_if_failing(run $run): int {
        global $DB;

        $limit = (int) get_config('tool_capscheduler', 'failurelimit');
        if ($limit <= 0 || (int) $run->get('origin') !== run::ORIGIN_SCHEDULE) {
            return 0;
        }
        $jobid = (int) $run->get('jobid');
        if (!$DB->get_field(job::TABLE, 'enabled', ['id' => $jobid])) {
            return 0;
        }

        // The last runs by the schedule, without missed and running ones.
        [$insql, $params] = $DB->get_in_or_equal([run::STATUS_RUNNING, run::STATUS_MISSED], SQL_PARAMS_NAMED, 'st', false);
        $params += ['jobid' => $jobid, 'origin' => run::ORIGIN_SCHEDULE];
        $statuses = $DB->get_fieldset_sql(
            "SELECT status FROM {" . run::TABLE . "}
              WHERE jobid = :jobid AND origin = :origin AND status $insql
           ORDER BY timestarted DESC, id DESC",
            $params,
            0,
            $limit
        );
        if (count($statuses) < $limit) {
            return 0;
        }
        foreach ($statuses as $status) {
            if ((int) $status !== run::STATUS_FAILED && (int) $status !== run::STATUS_ABORTED) {
                return 0;
            }
        }

        job::deactivate($jobid, false, $limit);
        return $limit;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Missed runs.

    /**
     * Report the runs of a job that were missed in one run of the scheduled task, in one notification.
     *
     * @param job $job The job.
     * @param run[] $runs The missed runs.
     * @param int $maxdelay Maximum delay of the job in seconds.
     */
    public static function report_missed(job $job, array $runs, int $maxdelay): void {
        if (!$runs) {
            return;
        }
        notifier::send('runproblem', (object) [
            'jobid' => (int) $job->get('id'),
            'name' => $job->get('name'),
            'status' => run::STATUS_MISSED,
            'times' => array_values(array_map(fn(run $run): int => (int) $run->get('timescheduled'), $runs)),
            'maxdelay' => $maxdelay,
        ], [$job->get('id')]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Message.

    /**
     * Build the text of a notification about a problem with a run, in the current language.
     *
     * Called by {@see notifier::deliver()}.
     *
     * The subject shows at once what happened (failed, aborted, missed) and
     * whether the job was deactivated.
     *
     * @param stdClass $data Data given to {@see notifier::send()} by {@see self::handle_finished()} or
     *     {@see self::report_missed()}; added by the notifier: the timezone of the recipient (timezone).
     * @return stdClass Subject (plain text), html and url of the notification.
     */
    public static function build_message(stdClass $data): stdClass {
        $format = get_string('strftimedatetime', 'langconfig');
        $timezone = $data->timezone ?? 99;
        $status = (int) $data->status;
        $joblink = html_writer::link(
            new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $data->jobid]),
            format_string($data->name)
        );
        $historyparams = ['jobid' => $data->jobid] + (!empty($data->runid) ? ['runid' => $data->runid] : []);
        $historyurl = new moodle_url('/admin/tool/capscheduler/history.php', $historyparams);

        $keys = [
            run::STATUS_FAILED => 'failed',
            run::STATUS_ABORTED => 'aborted',
            run::STATUS_MISSED => 'missed',
        ];
        $key = $keys[$status];
        $subject = get_string('message_runproblem_subject_' . $key, 'tool_capscheduler', $data->name);
        if (!empty($data->deactivated)) {
            $subject .= ' ' . get_string('message_runproblem_subject_deactivated', 'tool_capscheduler');
        }

        if ($status === run::STATUS_MISSED) {
            // Missed runs: the run times and the maximum delay.
            $html = html_writer::tag('p', get_string('message_runproblem_missed', 'tool_capscheduler', (object) [
                'link' => $joblink,
                'maxdelay' => format_time($data->maxdelay),
            ]));
            $html .= html_writer::alist(array_map(fn(int $time): string => userdate($time, $format, $timezone), $data->times));
            $html .= html_writer::tag('p', get_string('message_runproblem_missed_cron', 'tool_capscheduler'));
        } else {
            // Failed or aborted run: what happened, details of the run and its message.
            $html = html_writer::tag('p', get_string('message_runproblem_' . $key, 'tool_capscheduler', $joblink));
            $lines = [];
            if ($data->timescheduled !== null) {
                $scheduled = userdate($data->timescheduled, $format, $timezone);
                $lines[] = get_string('message_runproblem_scheduled', 'tool_capscheduler', $scheduled);
            }
            $started = userdate($data->timestarted, $format, $timezone);
            $lines[] = get_string('message_runproblem_started', 'tool_capscheduler', $started);
            $origin = run::get_origin_name($data->origin);
            $lines[] = get_string('message_runproblem_origin', 'tool_capscheduler', $origin);
            $html .= html_writer::alist($lines);
            if ($data->message !== '') {
                $html .= html_writer::tag('p', nl2br(s($data->message)));
            }
            if (!empty($data->deactivated)) {
                $deactivated = get_string('message_runproblem_deactivated', 'tool_capscheduler', $data->deactivated);
                $html .= html_writer::tag('p', html_writer::tag('strong', $deactivated));
            }
            if ($status === run::STATUS_ABORTED) {
                $precheckurl = new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $data->jobid]);
                $precheck = html_writer::link($precheckurl, get_string('message_prewarning_precheck', 'tool_capscheduler'));
                $html .= html_writer::tag('p', $precheck);
            }
        }
        $history = html_writer::link($historyurl, get_string('message_runproblem_history', 'tool_capscheduler'));
        $html .= html_writer::tag('p', $history);

        return (object) [
            'subject' => $subject,
            'html' => $html,
            'url' => $historyurl,
        ];
    }
}
