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
 * Pre-warnings: a notification with the precheck result before a scheduled run.
 *
 * Checked by the scheduled task {@see \tool_capscheduler\task\run_jobs} after
 * the due runs. A pre-warning is sent once per run time, at the lead time of
 * the plugin settings before the next run of an active job; if this falls on
 * a weekend or a holiday ({@see holiday}), it is sent on the working day before. Only the next run is announced,
 * so a job with short intervals gets one pre-warning per run at most. If the
 * job is activated shortly before its next run, the pre-warning is sent at
 * once.
 *
 * The run time that was announced is stored in the field warnsentfor of the
 * job. If the next run changes after a pre-warning, e.g. because the
 * schedule was changed, a new pre-warning is sent that names the run time
 * announced before.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prewarning {
    // ----------------------------------------------------------------------------------------------------------------
    // Time of the pre-warning.

    /**
     * Check whether pre-warnings are sent for a job: its own setting, or the global one.
     *
     * @param job $job The job.
     * @return bool True if pre-warnings are sent.
     */
    public static function is_enabled(job $job): bool {
        switch ((int) $job->get('warnmode')) {
            case job::WARN_ON:
                return true;
            case job::WARN_OFF:
                return false;
            default:
                return (bool) get_config('tool_capscheduler', 'prewarning');
        }
    }

    /**
     * Get the time when the pre-warning for a run is sent.
     *
     * The lead time of the plugin settings before the run; if this falls on
     * a Saturday, a Sunday or a considered holiday (in the timezone of the
     * server), the same time on the working day before.
     *
     * @param int $runtime The run time.
     * @return int Time of the pre-warning as Unix timestamp.
     */
    public static function get_warntime(int $runtime): int {
        $lead = (int) get_config('tool_capscheduler', 'prewarninglead');
        $time = (new \DateTimeImmutable('@' . ($runtime - $lead)))->setTimezone(\core_date::get_server_timezone_object());
        // At most one year back, in case every day is marked as holiday.
        for ($i = 0; $i < 366; $i++) {
            if ((int) $time->format('N') < 6 && !holiday::is_holiday($time->getTimestamp())) {
                break;
            }
            $time = $time->modify('-1 day');
        }
        return $time->getTimestamp();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Due pre-warnings.

    /**
     * Get the active jobs whose pre-warning for the next run is due and was not sent yet.
     *
     * A job whose next run is due itself is left out: the run follows at once.
     *
     * @param int $now The current time.
     * @return job[] The jobs, the one with the earliest next run first.
     */
    public static function get_due_jobs(int $now): array {
        $jobs = job::get_records_select(
            'enabled = 1 AND archived = 0 AND nextrun > ? AND (warnsentfor IS NULL OR warnsentfor <> nextrun)',
            [$now],
            'nextrun ASC, id ASC'
        );
        return array_values(array_filter(
            $jobs,
            fn(job $job): bool => self::is_enabled($job) && self::get_warntime((int) $job->get('nextrun')) <= $now
        ));
    }

    /**
     * Send the pre-warning for the next run of a job.
     *
     * The precheck runs now; the text is built later in the language of each
     * recipient ({@see self::build_message()}). The announced run time is
     * stored first, so a problem with queueing the notification cannot lead
     * to a new pre-warning with every run of the task.
     *
     * @param job $job The job.
     * @param int $now The current time.
     */
    public static function send(job $job, int $now): void {
        global $DB;

        $nextrun = (int) $job->get('nextrun');
        $announced = $job->get('warnsentfor') === null ? null : (int) $job->get('warnsentfor');
        $precheck = new precheck($job);

        $data = (object) [
            'jobid' => (int) $job->get('id'),
            'name' => $job->get('name'),
            'runtime' => $nextrun,
            // A run time announced before that has not come yet: the run time has changed.
            'previous' => ($announced !== null && $announced > $now && $announced !== $nextrun) ? $announced : null,
            'status' => $precheck->get_status(),
            // Number of items per status, in the order of the STATUS_* constants (0 to 3).
            'counts' => array_values($precheck->get_counts()),
            'joberrors' => count($precheck->get_job_errors()),
        ];

        $DB->set_field(job::TABLE, 'warnsentfor', $nextrun, ['id' => $job->get('id')]);
        notifier::send('prewarning', $data, [$job->get('id')]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Message.

    /**
     * Build the text of a pre-warning in the current language. Called by {@see notifier::deliver()}.
     *
     * The subject shows at once how important the pre-warning is: errors (the
     * run would be aborted), warnings, or no problems. A changed run time is
     * marked in the subject as well.
     *
     * @param stdClass $data Data given to {@see notifier::send()} by {@see self::send()}; added by the
     *     notifier: the timezone of the recipient (timezone).
     * @return stdClass Subject (plain text), html and url of the notification.
     */
    public static function build_message(stdClass $data): stdClass {
        $format = get_string('strftimedatetime', 'langconfig');
        $timezone = $data->timezone ?? 99;
        $time = userdate($data->runtime, $format, $timezone);
        $status = (int) $data->status;
        $precheckurl = new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $data->jobid]);
        $joburl = new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $data->jobid]);

        // Subject: the most severe result first.
        if ($status === precheck::STATUS_ERROR) {
            $subjectkey = 'message_prewarning_subject_error';
        } else if ($status === precheck::STATUS_WARNING) {
            $subjectkey = 'message_prewarning_subject_warning';
        } else {
            $subjectkey = 'message_prewarning_subject';
        }
        $subject = get_string($subjectkey, 'tool_capscheduler', (object) ['name' => $data->name, 'time' => $time]);
        if (!empty($data->previous)) {
            $subject .= ' ' . get_string('message_prewarning_subject_changed', 'tool_capscheduler');
        }

        // Text: run time, changed run time, counts of the precheck, what to do.
        $link = html_writer::link($joburl, format_string($data->name));
        $html = html_writer::tag('p', get_string('message_prewarning', 'tool_capscheduler', (object) [
            'link' => $link,
            'time' => $time,
        ]));
        if (!empty($data->previous)) {
            $previous = userdate($data->previous, $format, $timezone);
            $html .= html_writer::tag('p', get_string('message_prewarning_changed', 'tool_capscheduler', $previous));
        }

        $labels = [
            precheck::STATUS_ERROR => 'precheck_filter_error',
            precheck::STATUS_WARNING => 'precheck_filter_warning',
            precheck::STATUS_UNCHANGED => 'precheck_filter_unchanged',
            precheck::STATUS_OK => 'precheck_filter_ok',
        ];
        $lines = [];
        foreach ($labels as $key => $label) {
            $lines[] = get_string($label, 'tool_capscheduler') . ': ' . (int) ($data->counts[$key] ?? 0);
        }
        $html .= html_writer::alist($lines);
        if (!empty($data->joberrors)) {
            $html .= html_writer::tag('p', get_string('message_prewarning_joberrors', 'tool_capscheduler', $data->joberrors));
        }

        if ($status === precheck::STATUS_ERROR) {
            $error = get_string('message_prewarning_error', 'tool_capscheduler');
            $html .= html_writer::tag('p', html_writer::tag('strong', $error));
        } else if ($status === precheck::STATUS_WARNING) {
            $html .= html_writer::tag('p', get_string('message_prewarning_warning', 'tool_capscheduler'));
        }
        $precheck = html_writer::link($precheckurl, get_string('message_prewarning_precheck', 'tool_capscheduler'));
        $html .= html_writer::tag('p', $precheck);

        return (object) [
            'subject' => $subject,
            'html' => $html,
            'url' => $precheckurl,
        ];
    }
}
