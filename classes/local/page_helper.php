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

use core\output\notification;
use html_table;
use html_table_cell;
use html_table_row;
use html_writer;
use moodle_url;
use stdClass;

/**
 * Small helpers shared by the pages of the plugin.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_helper {
    // ----------------------------------------------------------------------------------------------------------------
    // Navigation between the pages and back to the job list.

    /**
     * URL of the job list tab that contains the job.
     *
     * Archived jobs are in the tab "Archive", all others in the tab "Jobs".
     * Used for "Back" and for returning after saving, so the administrator
     * comes back to where the job is listed.
     *
     * @param job|null $job The job, or null for a new job.
     * @return moodle_url URL of the job list.
     */
    public static function job_list_url(?job $job): moodle_url {
        $params = ($job && $job->get('archived')) ? ['archived' => 1] : [];
        return new moodle_url('/admin/tool/capscheduler/index.php', $params);
    }

    /**
     * Render a "Back" button, e.g. from the targets page back to the job list.
     *
     * Used inside {@see self::job_navigation()}, which also adds the spacing below.
     *
     * @param moodle_url $url Page to go back to.
     * @return string HTML of the button.
     */
    public static function back_button(moodle_url $url): string {
        return html_writer::link($url, get_string('back'), ['class' => 'btn btn-secondary']);
    }

    /**
     * Render the navigation bar at the top of the pages of a job.
     *
     * Shows the "Back" button to the job list, a vertical divider and a
     * selection to jump directly between the pages of the job that are on the
     * same level (currently targets, rules, precheck and history; for a
     * reverse job its entries instead of targets and rules). Further pages are
     * added to $pages below. The selection uses the Moodle element url_select,
     * which opens the chosen page right away.
     *
     * @param int $jobid ID of the job.
     * @param string $current Key of the current page in $pages, e.g. 'targets' or 'rules'.
     * @return string HTML of the navigation bar.
     */
    public static function job_navigation(int $jobid, string $current): string {
        global $OUTPUT;

        // Pages of a job on the same level. The key is also the string key of the page name.
        // A reverse job has entries instead of targets and rules.
        $job = new job($jobid);
        if ($job->is_reverse()) {
            $pages = ['reverse_entries' => new moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $jobid])];
        } else {
            $pages = [
                'targets' => new moodle_url('/admin/tool/capscheduler/targets.php', ['jobid' => $jobid]),
                'rules' => new moodle_url('/admin/tool/capscheduler/rules.php', ['jobid' => $jobid]),
            ];
        }
        $pages += [
            'precheck' => new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $jobid]),
            'history' => new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $jobid]),
        ];
        $options = [];
        foreach ($pages as $key => $url) {
            $options[$url->out(false)] = get_string($key, 'tool_capscheduler');
        }
        $select = new \url_select($options, $pages[$current]->out(false), null);
        $select->set_label(get_string('job_navigation', 'tool_capscheduler'), ['class' => 'visually-hidden']);

        return html_writer::div(
            self::back_button(self::job_list_url($job)) .
            html_writer::span('', 'tool-capscheduler-divider', ['aria-hidden' => 'true']) .
            $OUTPUT->render($select),
            'tool-capscheduler-nav d-flex align-items-center mb-3'
        );
    }

    /**
     * Redirect after a job or one of its targets or rules was changed.
     *
     * Every change deactivates a job. If the job was active before the change,
     * the administrator gets a warning that it has to be activated again
     * instead of the normal success message.
     *
     * @param moodle_url $url Page to return to.
     * @param int $jobid ID of the changed job.
     * @param bool $wasenabled Whether the job was active before the change.
     * @param string $message Success message shown if the job was not deactivated.
     */
    public static function redirect_after_change(moodle_url $url, int $jobid, bool $wasenabled, string $message): void {
        $job = new job($jobid);
        if ($wasenabled && !$job->get('enabled')) {
            redirect(
                $url,
                get_string('job_deactivated', 'tool_capscheduler', format_string($job->get('name'))),
                null,
                notification::NOTIFY_WARNING
            );
        }
        redirect($url, $message, null, notification::NOTIFY_SUCCESS);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Notices and parts of a page.

    /**
     * Render the notice that a job is archived and can only be viewed.
     *
     * @param job|null $job The job, or null for a new job.
     * @return string HTML of the notice, or an empty string if the job is not archived.
     */
    public static function archived_notice(?job $job): string {
        global $OUTPUT;

        if (!$job || !$job->get('archived')) {
            return '';
        }
        return $OUTPUT->notification(get_string('job_archivednotice', 'tool_capscheduler'), 'info', false);
    }

    /**
     * Show the sticky footer at the end of the page when JavaScript is not available.
     *
     * The theme moves the sticky footer out of the window and only shows it
     * with JavaScript. Without JavaScript, the buttons in it (e.g. "Save")
     * would be missing. The style in the noscript block only applies then and
     * shows the footer as a normal block at its place in the page.
     *
     * @return string HTML of the noscript block.
     */
    public static function noscript_sticky_footer(): string {
        return html_writer::tag(
            'noscript',
            html_writer::tag('style', '.stickyfooter { position: static; transform: none; }')
        );
    }

    /**
     * Render the information on the scheduled task that runs the jobs, for the plugin settings.
     *
     * Shows how often the task runs at the latest, with a link to change its
     * schedule, or a warning if it is disabled.
     *
     * @return string HTML of the information.
     */
    public static function task_info(): string {
        global $OUTPUT;

        $classname = \tool_capscheduler\task\run_jobs::class;
        $name = (new $classname())->get_name();
        $url = new moodle_url('/admin/tool/task/scheduledtasks.php', ['action' => 'edit', 'task' => $classname]);
        $link = html_writer::link($url, get_string('setting_task_edit', 'tool_capscheduler'));

        $interval = scheduler::get_task_interval();
        if ($interval === null) {
            $text = get_string('setting_task_disabled', 'tool_capscheduler', $name) . ' ' . $link;
            return $OUTPUT->notification($text, notification::NOTIFY_ERROR, false);
        }
        $a = (object) ['name' => $name, 'interval' => format_time($interval)];
        return html_writer::div(get_string('setting_task', 'tool_capscheduler', $a) . ' ' . $link);
    }

    /**
     * Render the list of jobs that cannot run because their maximum delay is too short, for the plugin settings.
     *
     * See {@see scheduler::get_jobs_with_short_maxdelay()}. Each job links to
     * its settings.
     *
     * @return string HTML of the warning; empty if all jobs can run or the scheduled task is disabled.
     */
    public static function short_maxdelay_notice(): string {
        global $OUTPUT;

        $interval = scheduler::get_task_interval();
        if ($interval === null) {
            return '';
        }
        $jobs = scheduler::get_jobs_with_short_maxdelay($interval);
        if (!$jobs) {
            return '';
        }

        $items = [];
        foreach ($jobs as $job) {
            $url = new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $job->get('id')]);
            $items[] = html_writer::link($url, format_string($job->get('name')));
        }
        $text = get_string('setting_maxdelay_jobs', 'tool_capscheduler', format_time($interval)) . html_writer::alist($items);
        return $OUTPUT->notification($text, notification::NOTIFY_ERROR, false);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Elements of lists and tables.

    /**
     * Render a delete icon that asks for confirmation in a modal dialogue.
     *
     * Shows the Moodle trash icon (t/delete) as link. Uses the confirmation
     * modal of Moodle core (module core/utility, loaded on every page),
     * configured only by data attributes: clicking the icon opens the modal,
     * and confirming it opens $deleteurl. That page deletes and reloads the
     * list with a notice.
     *
     * Without JavaScript, the link opens $confirmurl instead, which shows the
     * classic confirmation page. So deleting always needs a confirmation.
     *
     * @param moodle_url $confirmurl Confirmation page, used without JavaScript.
     * @param moodle_url $deleteurl URL that deletes directly (with confirm=1 and sesskey).
     * @param string $stringkey Key of the question shown in the modal, from this plugin's language file.
     * @param string|\stdClass $a Value(s) for the placeholder(s) in the confirmation text.
     * @return string HTML of the link.
     */
    public static function delete_link(
        moodle_url $confirmurl,
        moodle_url $deleteurl,
        string $stringkey,
        string|\stdClass $a
    ): string {
        global $OUTPUT;

        return html_writer::link($confirmurl, $OUTPUT->pix_icon('t/delete', get_string('delete')), [
            'data-modal' => 'confirmation',
            'data-modal-title-str' => json_encode(['delete', 'core']),
            'data-modal-content-str' => json_encode([$stringkey, 'tool_capscheduler', $a]),
            'data-modal-yes-button-str' => json_encode(['delete', 'core']),
            'data-modal-destination' => $deleteurl->out(false),
        ]);
    }

    /**
     * Render the info icon for a description, optionally with additional details.
     *
     * Hovering shows a shortened tooltip, clicking opens a modal with the full
     * description (see amd/src/description_modal.js). The additional details,
     * e.g. the schedule of a job, are shown in the modal below the description.
     * Without description and details no icon is shown.
     *
     * @param string $title Title of the modal, usually the name of the job or folder.
     * @param string|null $text Description, may be empty.
     * @param int $format Format of the description (FORMAT_*).
     * @param string $details Additional HTML for the modal, e.g. from {@see self::schedule_details()}.
     * @return string HTML of the icon, or an empty string.
     */
    public static function description_icon(string $title, ?string $text, int $format, string $details = ''): string {
        global $OUTPUT;

        $html = '';
        if ($text !== null && trim(html_to_text($text, 0, false)) !== '') {
            $html = format_text($text, $format, ['context' => \context_system::instance()]);
        }
        if ($html === '' && $details === '') {
            return '';
        }
        $body = $html;
        if ($details !== '') {
            $body .= html_writer::div($details, $html !== '' ? 'mt-3' : '');
        }

        return html_writer::tag('button', $OUTPUT->pix_icon('i/info', ''), [
            'type' => 'button',
            'class' => 'btn btn-link p-0 ms-1 align-baseline tool-capscheduler-description',
            'aria-label' => get_string('description_show', 'tool_capscheduler'),
            'data-bs-toggle' => 'tooltip',
            'title' => shorten_text(html_to_text($html !== '' ? $html : $details, 0, false), 200),
            'data-description-title' => $title,
            'data-description' => $body,
        ]);
    }

    /**
     * Render the links between a reverse job and its original.
     *
     * For a reverse job: "Reverse job of: <original>", or a note that the
     * original was deleted. For a normal job: "Reverse jobs: <links>", if
     * reverse jobs were created from it. Shown below the name in the job
     * list and in the job form.
     *
     * @param job $job The job.
     * @return string HTML of the links; empty for a normal job without reverse jobs.
     */
    public static function reverse_note(job $job): string {
        $link = fn(job $other): string => html_writer::link(
            new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $other->get('id')]),
            format_string($other->get('name'))
        );

        if ($job->is_reverse()) {
            $original = $job->get('reverseofjobid') ? job::get_record(['id' => $job->get('reverseofjobid')]) : null;
            $text = $original
                ? get_string('reverse_of', 'tool_capscheduler', $link($original))
                : get_string('reverse_ofdeleted', 'tool_capscheduler');
        } else {
            $reverses = $job->get_reverse_jobs();
            if (!$reverses) {
                return '';
            }
            $text = get_string('reverse_jobs', 'tool_capscheduler', implode(', ', array_map($link, $reverses)));
        }
        return html_writer::div($text, 'small text-muted');
    }

    /**
     * Render the schedule of a job for the job list: the next run and a short summary below.
     *
     * The next run is calculated at the time of the call, so it is up to date
     * even if the value stored in the job is not. The summary is only shown on
     * wide screens (from 1400 px); on narrow ones it is in the modal of the
     * info icon of the job, see {@see self::schedule_details()}.
     *
     * @param job $job The job.
     * @return string HTML of the cell.
     */
    public static function schedule_cell(job $job): string {
        $now = time();
        $type = (int) $job->get('scheduletype');
        if ($type === job::SCHEDULE_NONE) {
            return html_writer::span(get_string('job_schedule_none', 'tool_capscheduler'), 'text-muted');
        }

        $nextrun = $job->calculate_nextrun($now);
        if ($type === job::SCHEDULE_INTERVAL) {
            $summary = self::interval_summary($job, true);
            $ended = get_string('job_schedule_ended', 'tool_capscheduler');
        } else {
            $runtimes = $job->get_runtimes();
            $summary = get_string('job_schedule_listopen', 'tool_capscheduler', (object) [
                'open' => count(array_filter($runtimes, fn(int $runtime): bool => $runtime > $now)),
                'total' => count($runtimes),
            ]);
            $ended = get_string('job_schedule_listpast', 'tool_capscheduler');
        }

        if ($nextrun === null) {
            return html_writer::span($ended, 'text-muted');
        }
        return html_writer::div(self::format_runtime($nextrun), 'fw-bold')
            . html_writer::div($summary, 'small text-muted d-none d-xxl-block');
    }

    /**
     * Render the full schedule of a job for the modal of the info icon.
     *
     * Interval: rhythm, start and end date. Fixed run times: the whole list,
     * past run times struck through. Both are followed by the next run. The
     * last run comes at the end, also for jobs without schedule; on narrow
     * screens the job list shows it only here.
     *
     * @param job $job The job.
     * @return string HTML of the schedule.
     */
    public static function schedule_details(job $job): string {
        $now = time();
        $type = (int) $job->get('scheduletype');
        $lines = [];

        if ($type === job::SCHEDULE_NONE) {
            $lines[] = get_string('job_scheduletype_none', 'tool_capscheduler');
        } else if ($type === job::SCHEDULE_INTERVAL) {
            $lines[] = self::interval_summary($job, false);
            $lines[] = get_string('job_startdate', 'tool_capscheduler') . ': ' . self::format_date((int) $job->get('startdate'));
            $lines[] = get_string('job_enddate', 'tool_capscheduler') . ': ' . ($job->get('enddate')
                ? self::format_date((int) $job->get('enddate'))
                : get_string('job_schedule_noend', 'tool_capscheduler'));
        } else {
            $lines[] = get_string('job_scheduletype_list', 'tool_capscheduler') . ':';
            $runtimes = [];
            foreach ($job->get_runtimes() as $runtime) {
                $text = self::format_runtime($runtime);
                $runtimes[] = $runtime > $now ? $text : html_writer::tag('del', $text, ['class' => 'text-muted']);
            }
            $lines[] = html_writer::alist($runtimes, ['class' => 'mb-0']);
        }

        if ($type !== job::SCHEDULE_NONE) {
            $nextrun = $job->calculate_nextrun($now);
            $ended = $type === job::SCHEDULE_INTERVAL ? 'job_schedule_ended' : 'job_schedule_listpast';
            $lines[] = get_string('job_nextrun', 'tool_capscheduler') . ': ' . ($nextrun !== null
                ? html_writer::tag('strong', self::format_runtime($nextrun))
                : get_string($ended, 'tool_capscheduler'));
        }

        // The last run, which the job list only shows on wide screens.
        $run = run::get_last_for_job($job->get('id'));
        if ($run) {
            $lines[] = get_string('history_lastrun', 'tool_capscheduler', (object) [
                'time' => userdate($run->get('timestarted'), get_string('strftimedatetimeshort', 'core_langconfig')),
                'status' => $run->get_status_name(),
            ]);
        }

        return html_writer::tag('h5', get_string('job_schedule', 'tool_capscheduler'))
            . html_writer::alist($lines, ['class' => 'list-unstyled mb-0']);
    }

    /**
     * Render the last run of a job for the job list, as link to the history of the job.
     *
     * Runs that failed, were aborted or missed are shown in red. Like the
     * summary of the schedule, the line is only shown on wide screens.
     *
     * @param job $job The job.
     * @return string HTML of the line, or an empty string if the job has not run yet.
     */
    public static function last_run(job $job): string {
        $run = run::get_last_for_job($job->get('id'));
        if (!$run) {
            return '';
        }
        $text = get_string('history_lastrun', 'tool_capscheduler', (object) [
            'time' => userdate($run->get('timestarted'), get_string('strftimedatetimeshort', 'core_langconfig')),
            'status' => $run->get_status_name(),
        ]);
        $url = new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $job->get('id')]);
        return html_writer::div(
            html_writer::link($url, $text, ['class' => $run->has_failed() ? 'text-danger fw-bold' : 'text-muted']),
            'small mt-1 d-none d-xxl-block'
        );
    }

    /**
     * Describe the schedule of a job in a few words, e.g. "Every 7 days at 08:00" or "Fixed run times".
     *
     * Used on the page of the upcoming runs, where every row is one run time
     * and only the kind of schedule is of interest.
     *
     * @param job $job The job.
     * @return string The description, plain text.
     */
    public static function schedule_rhythm(job $job): string {
        switch ((int) $job->get('scheduletype')) {
            case job::SCHEDULE_INTERVAL:
                return self::interval_summary($job, false);
            case job::SCHEDULE_LIST:
                return get_string('job_scheduletype_list', 'tool_capscheduler');
            default:
                return get_string('job_schedule_none', 'tool_capscheduler');
        }
    }

    /**
     * Describe the rhythm of an interval schedule, e.g. "Every 7 days at 08:00".
     *
     * @param job $job A job with an interval schedule.
     * @param bool $withend Whether to add the end date, e.g. "· until 30/06/26".
     * @return string The description.
     */
    private static function interval_summary(job $job, bool $withend): string {
        $time = (int) $job->get('intervaltime');
        $timetext = sprintf('%02d:%02d', intdiv($time, HOURSECS), intdiv($time % HOURSECS, MINSECS));
        $days = (int) $job->get('intervaldays');

        $summary = $days === 1
            ? get_string('job_schedule_daily', 'tool_capscheduler', $timetext)
            : get_string('job_schedule_everyndays', 'tool_capscheduler', (object) ['days' => $days, 'time' => $timetext]);
        if ($withend && $job->get('enddate')) {
            $enddate = self::format_date((int) $job->get('enddate'));
            $summary .= ' · ' . get_string('job_schedule_until', 'tool_capscheduler', $enddate);
        }
        return $summary;
    }

    /**
     * Format a run time (date and time) in the timezone of the site, like the schedule itself.
     *
     * @param int $time Unix timestamp.
     * @return string The formatted date and time.
     */
    private static function format_runtime(int $time): string {
        return userdate($time, get_string('strftimedatetimeshort', 'core_langconfig'), \core_date::get_server_timezone());
    }

    /**
     * Format a date of the schedule in the timezone of the site.
     *
     * @param int $time Unix timestamp.
     * @return string The formatted date.
     */
    private static function format_date(int $time): string {
        return userdate($time, get_string('strftimedatefullshort', 'core_langconfig'), \core_date::get_server_timezone());
    }

    /**
     * Escape a text for HTML that Moodle may already have formatted, e.g. a name from format_string().
     *
     * format_string() turns "&" into "&amp;". Escaping that result again with s() would show "&amp;"
     * on the page, e.g. for a course category "Teaching & Studies". So entities are decoded first and
     * the text is then escaped exactly once. Works for plain text as well.
     *
     * @param string $text Plain text or text formatted for HTML.
     * @return string Text escaped for HTML.
     */
    public static function escape(string $text): string {
        return s(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Render a number with a tooltip that lists the items behind it.
     *
     * Used in the job list for the number of targets and rules. The tooltip
     * shows at most $max items, followed by "… and N more" if there are more.
     * With a URL, the number links to the page with the full list.
     *
     * @param int $count Number to show.
     * @param string[] $items Items for the tooltip, already sorted; plain text or formatted names, see {@see self::escape()}.
     * @param moodle_url|null $url Page with the full list, or null for no link.
     * @param int $max Maximum number of items in the tooltip.
     * @return string HTML of the number.
     */
    public static function count_with_list(int $count, array $items, ?moodle_url $url = null, int $max = 10): string {
        if ($count === 0 || !$items) {
            return (string) $count;
        }
        $lines = array_map([self::class, 'escape'], array_slice($items, 0, $max));
        if (count($items) > $max) {
            $lines[] = s(get_string('list_more', 'tool_capscheduler', count($items) - $max));
        }

        $attributes = [
            'class' => 'tool-capscheduler-count',
            'data-bs-toggle' => 'tooltip',
            'data-bs-html' => 'true',
            'title' => implode('<br>', $lines),
        ];
        if ($url) {
            return html_writer::link($url, $count, $attributes);
        }
        return html_writer::span($count, '', $attributes + ['tabindex' => 0]);
    }

    /**
     * Render the name of a target with its path of ID numbers below it.
     *
     * The path is shown smaller and muted, so the name stays the main
     * information. Used in the target list and in the search of the target form.
     *
     * @param string $name Name of the target, see {@see target::get_display_name()}.
     * @param string $idnumberpath Path of ID numbers, see {@see target::get_idnumber_path()}.
     * @return string HTML of the name.
     */
    public static function target_name(string $name, string $idnumberpath): string {
        $html = self::escape($name);
        if ($idnumberpath !== '') {
            $html .= html_writer::div(s($idnumberpath), 'small text-muted');
        }
        return $html;
    }

    /**
     * Render the arrow in front of a row that shows or hides a row with details below it.
     *
     * The details are loaded from the server the first time the row is
     * expanded, by a fragment in lib.php (amd/src/expandable_rows.js). The
     * arrow needs JavaScript, so it is hidden in the HTML and shown by the
     * module; pages offer a link to the details as well for use without it.
     *
     * @param string $detailsid ID of the row with the details, see {@see self::details_row()}.
     * @param string $fragment Name of the fragment in lib.php, without the prefix "tool_capscheduler_output_fragment_".
     * @param int $id ID given to the fragment, e.g. of the run or the job.
     * @param string $stringkey Key of the label of the arrow, from this plugin's language file.
     * @return string HTML of the button.
     */
    public static function details_toggle(string $detailsid, string $fragment, int $id, string $stringkey): string {
        global $OUTPUT;

        $label = get_string($stringkey, 'tool_capscheduler');
        return html_writer::tag('button', $OUTPUT->pix_icon('t/collapsed', ''), [
            'type' => 'button',
            'class' => 'btn btn-link p-0 me-1 d-none tool-capscheduler-toggle',
            'data-action' => 'tool_capscheduler-toggle-details',
            'data-fragment' => $fragment,
            'data-id' => $id,
            'aria-expanded' => 'false',
            'aria-controls' => $detailsid,
            'title' => $label,
            'aria-label' => $label,
        ]);
    }

    /**
     * Render the hidden row with details below a row, see {@see self::details_toggle()}.
     *
     * The row spans all columns and shows "Loading..." until the details are
     * loaded. It has the stripe of the row it belongs to.
     *
     * @param string $detailsid ID of the row, as given to {@see self::details_toggle()}.
     * @param int $colspan Number of columns of the table.
     * @param bool $stripe Whether the row it belongs to is striped.
     * @return html_table_row The row.
     */
    public static function details_row(string $detailsid, int $colspan, bool $stripe): html_table_row {
        $cell = new html_table_cell(html_writer::div(get_string('loading'), 'text-muted', ['data-region' => 'details']));
        $cell->colspan = $colspan;
        $cell->attributes['class'] = 'tool-capscheduler-details';
        $row = new html_table_row([$cell]);
        $row->id = $detailsid;
        $row->attributes['hidden'] = 'hidden';
        if ($stripe) {
            $row->attributes['class'] = 'tool-capscheduler-stripe';
        }
        return $row;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Precheck.

    /**
     * Render the number of precheck results per status as a short list.
     *
     * Shows errors, warnings, unchanged and ok in this order, e.g. "Errors: 1".
     * Used where only a summary is needed, e.g. when a job is activated from
     * the job list.
     *
     * @param precheck $precheck The precheck.
     * @return string HTML of the list.
     */
    public static function precheck_counts(precheck $precheck): string {
        $counts = $precheck->get_counts();
        $labels = [
            precheck::STATUS_ERROR => 'precheck_filter_error',
            precheck::STATUS_WARNING => 'precheck_filter_warning',
            precheck::STATUS_UNCHANGED => 'precheck_filter_unchanged',
            precheck::STATUS_OK => 'precheck_filter_ok',
        ];
        $lines = [];
        foreach ($labels as $status => $key) {
            $lines[] = get_string($key, 'tool_capscheduler') . ': ' . $counts[$status];
        }
        return html_writer::alist($lines);
    }

    /**
     * Render the result of a precheck in one line, e.g. "Errors: 0 · Warnings: 1 · Unchanged: 3 · OK: 5".
     *
     * Errors of the job as a whole count as errors. Errors and warnings are
     * highlighted as soon as there are any.
     *
     * @param precheck $precheck The precheck.
     * @return string HTML of the line.
     */
    public static function precheck_summary(precheck $precheck): string {
        $counts = $precheck->get_counts();
        $counts[precheck::STATUS_ERROR] += count($precheck->get_job_errors());
        $labels = [
            precheck::STATUS_ERROR => ['precheck_filter_error', 'fw-bold text-danger'],
            precheck::STATUS_WARNING => ['precheck_filter_warning', 'fw-bold text-warning-emphasis'],
            precheck::STATUS_UNCHANGED => ['precheck_filter_unchanged', ''],
            precheck::STATUS_OK => ['precheck_filter_ok', ''],
        ];
        $parts = [];
        foreach ($labels as $status => [$key, $class]) {
            $text = get_string($key, 'tool_capscheduler') . ': ' . $counts[$status];
            $parts[] = ($counts[$status] && $class !== '') ? html_writer::span($text, $class) : $text;
        }
        return implode(' · ', $parts);
    }

    /**
     * Render the precheck results of a job as table: target, rule, current and new value, affected, result.
     *
     * Used by the precheck page (with the filter applied to the items) and by
     * the expandable rows of the confirmation pages, see {@see self::precheck_problems()}.
     *
     * @param precheck $precheck The precheck.
     * @param stdClass[] $items Items to show, see {@see precheck::get_items()}.
     * @return string HTML of the table.
     */
    public static function precheck_table(precheck $precheck, array $items): string {
        $permissions = rule::get_permission_names();
        // Badge per status: string key and colour class of the theme.
        $badges = [
            precheck::STATUS_OK => ['precheck_status_ok', 'bg-success'],
            precheck::STATUS_UNCHANGED => ['precheck_status_unchanged', 'bg-secondary'],
            precheck::STATUS_WARNING => ['precheck_status_warning', 'bg-warning text-dark'],
            precheck::STATUS_ERROR => ['precheck_status_error', 'bg-danger'],
        ];
        $coursejob = ((int) $precheck->get_job()->get('targetlevel') === CONTEXT_COURSE);

        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table tool-capscheduler-precheck';
        $table->head = [
            get_string('precheck_col_target', 'tool_capscheduler'),
            get_string('role'),
            get_string('capability', 'role'),
            get_string('precheck_col_current', 'tool_capscheduler'),
            get_string('precheck_col_new', 'tool_capscheduler'),
            get_string('precheck_col_affected', 'tool_capscheduler'),
            get_string('precheck_col_result', 'tool_capscheduler'),
        ];
        $table->colclasses = ['', '', '', '', '', '', 'text-center'];
        $stripe = false;
        foreach ($items as $item) {
            // Capability: readable name and technical name. A missing capability has no readable name.
            if (get_capability_info($item->capability, false)) {
                $capability = get_capability_string($item->capability) . html_writer::empty_tag('br') .
                    html_writer::tag('small', s($item->capability), ['class' => 'text-muted']);
            } else {
                $capability = s($item->capability);
            }
            // Values: "Not set" if there is no override in the target.
            $current = ($item->current === null) ? get_string('notset', 'role') : ($permissions[$item->current] ?? $item->current);
            $new = $permissions[$item->target] ?? $item->target;
            // Affected course categories and courses; unknown if the target has an error.
            if ($item->status === precheck::STATUS_ERROR) {
                $affected = '–';
            } else if ($coursejob) {
                $affected = get_string('precheck_affected_course', 'tool_capscheduler');
            } else {
                $affected = get_string('precheck_affected', 'tool_capscheduler', (object) [
                    'categories' => $item->categories,
                    'courses' => $item->courses,
                ]);
            }
            // Result: badge and the messages below it. The column is centred, the messages stay left-aligned.
            [$badgekey, $badgeclass] = $badges[$item->status];
            $result = html_writer::div(html_writer::span(get_string($badgekey, 'tool_capscheduler'), 'badge ' . $badgeclass));
            // On narrow screens the short versions, with the full text as tooltip.
            if ($item->messages) {
                $result .= html_writer::alist(
                    array_map([self::class, 'responsive_message'], $item->messages, $item->shortmessages),
                    ['class' => 'small mb-0 mt-1 ps-3 d-inline-block text-start']
                );
            }

            $row = new html_table_row([
                self::escape($item->contextname),
                s($item->rolename),
                $capability,
                $current,
                $new,
                $affected,
                $result,
            ]);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $stripe = !$stripe;
            $table->data[] = $row;
        }
        return html_writer::table($table);
    }

    /**
     * Render a message that is abbreviated on narrow screens (below 992 px).
     *
     * Used for the messages of the precheck table, whose rows would get very
     * high on narrow screens. Both versions are in the HTML; the classes of
     * Bootstrap show the one that fits the screen width. The short version
     * has the full text as tooltip, also when tapped (it can get the focus),
     * and screen readers read the full text. Like
     * {@see \tool_capscheduler\reportbuilder\local\entities\job::responsive_text()},
     * but for texts that are already built.
     *
     * @param string $full The full message, plain text.
     * @param string $short The short version, plain text.
     * @return string HTML of the message.
     */
    public static function responsive_message(string $full, string $short): string {
        if ($full === $short) {
            return self::escape($full);
        }
        $abbreviation = html_writer::span(self::escape($short), '', ['aria-hidden' => 'true']) .
            html_writer::span(self::escape($full), 'visually-hidden');
        return html_writer::span(self::escape($full), 'd-none d-lg-inline') .
            html_writer::span($abbreviation, 'd-lg-none', [
                'title' => html_entity_decode($full, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'data-bs-toggle' => 'tooltip',
                'tabindex' => 0,
            ]);
    }

    /**
     * Render the patterns of a job with the course categories or courses they find at the moment.
     *
     * Shown on the precheck page above the table, so the administrator sees
     * which targets the patterns stand for before the job runs. A pattern
     * that finds nothing is marked.
     *
     * @param precheck $precheck The precheck.
     * @return string HTML of the table, empty if the job has no patterns.
     */
    public static function precheck_patterns(precheck $precheck): string {
        global $OUTPUT;

        $patterns = $precheck->get_patterns();
        if (!$patterns) {
            return '';
        }
        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table';
        $table->head = [
            get_string('pattern_pattern', 'tool_capscheduler'),
            get_string('pattern_matches', 'tool_capscheduler'),
        ];
        $stripe = false;
        foreach ($patterns as $pattern) {
            $found = $pattern->names
                ? html_writer::alist(array_map('s', $pattern->names), ['class' => 'mb-0'])
                : html_writer::span(get_string('pattern_nomatch', 'tool_capscheduler'), 'text-warning');
            $row = new html_table_row([s($pattern->label), $found]);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $stripe = !$stripe;
            $table->data[] = $row;
        }
        // Space below, so the filter of the precheck table does not stick to this table.
        return html_writer::div(
            $OUTPUT->heading(get_string('patterns', 'tool_capscheduler'), 3) . html_writer::table($table),
            'mb-4'
        );
    }

    /**
     * Render only the errors and warnings of a precheck, for the expandable rows of the confirmation pages.
     *
     * Errors of the job as a whole come first, then the table of the items
     * with errors or warnings. Shows as many items as given by $limit; if
     * there are more, a link leads to the precheck page with all of them.
     * If there are neither errors nor warnings, a short note says so.
     *
     * @param precheck $precheck The precheck.
     * @param int|null $limit Maximum number of items to show, null for all; see {@see self::get_detail_limit()}.
     * @return string HTML of the errors and warnings, or of the note.
     */
    public static function precheck_problems(precheck $precheck, ?int $limit): string {
        global $OUTPUT;

        $items = array_filter(
            $precheck->get_items(),
            fn(stdClass $item): bool => in_array($item->status, [precheck::STATUS_ERROR, precheck::STATUS_WARNING], true)
        );
        $joberrors = $precheck->get_job_errors();
        if (!$items && !$joberrors) {
            return html_writer::div(get_string('precheck_noproblems', 'tool_capscheduler'), 'text-success');
        }

        $html = '';
        if ($joberrors) {
            $html .= $OUTPUT->notification(html_writer::alist($joberrors, ['class' => 'mb-0']), notification::NOTIFY_ERROR, false);
        }
        if ($items) {
            $html .= self::precheck_table($precheck, array_slice($items, 0, $limit));
        }
        if ($limit !== null && count($items) > $limit) {
            $url = new moodle_url('/admin/tool/capscheduler/precheck.php', [
                'jobid' => $precheck->get_job()->get('id'),
                'show' => 'problems',
            ]);
            $html .= html_writer::link(
                $url,
                get_string('precheck_showall', 'tool_capscheduler', count($items)),
                ['target' => '_blank']
            );
        }
        return $html;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Confirmation of actions on jobs.

    /**
     * Render the table of a confirmation page for an action on one or more jobs.
     *
     * One row per job: the name and whether the action is carried out or
     * skipped, and why. Jobs that no longer exist are left out.
     *
     * For activating and running, the short result of the precheck is shown
     * as well. In front of the name are two elements:
     * - an arrow that shows or hides the errors and warnings of the precheck
     *   in a row below the job. They are loaded only when the row is expanded
     *   (amd/src/expandable_rows.js, fragment precheck_problems in lib.php).
     *   The arrow needs JavaScript and is hidden without it.
     * - a link to the full precheck. It opens in a new tab, so the
     *   confirmation page with the selection stays open. Without JavaScript
     *   it is the way to see the errors and warnings.
     *
     * Used by bulk.php (several jobs) and run.php (one job), so both pages look the same.
     *
     * @param string $action The action, see {@see bulk}.
     * @param int[] $jobids IDs of the jobs.
     * @return stdClass The table ("html"), the number of jobs ("count") and of jobs
     *     the action is carried out for ("processable").
     */
    public static function bulk_table(string $action, array $jobids): stdClass {
        global $OUTPUT, $PAGE;

        $withprecheck = in_array($action, ['activate', 'run'], true);
        if ($withprecheck) {
            $PAGE->requires->js_call_amd('tool_capscheduler/expandable_rows', 'init', [\context_system::instance()->id]);
        }
        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table';
        $table->head = [get_string('job_name', 'tool_capscheduler')];
        if ($withprecheck) {
            $table->head[] = get_string('precheck', 'tool_capscheduler');
        }
        $table->head[] = get_string('bulk_result', 'tool_capscheduler');

        $count = 0;
        $processable = 0;
        $stripe = false;
        foreach (array_unique(array_map('intval', $jobids)) as $jobid) {
            $job = job::get_record(['id' => $jobid]);
            if (!$job) {
                continue;
            }
            $name = format_string($job->get('name'));
            $cells = [$name];
            $precheck = null;
            $detailsid = 'tool-capscheduler-precheck-' . $jobid;
            if ($withprecheck) {
                $precheck = new precheck($job);
                $cells[0] = self::details_toggle($detailsid, 'precheck_problems', $jobid, 'precheck_toggle') .
                    $OUTPUT->action_icon(
                        new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $jobid, 'show' => 'problems']),
                        new \pix_icon('i/outcomes', get_string('precheck_title', 'tool_capscheduler', $name)),
                        null,
                        ['target' => '_blank']
                    ) . $name;
                $cells[] = self::precheck_summary($precheck);
            }

            $reason = bulk::check($action, $job);
            if ($reason === null) {
                $processable++;
                $key = $precheck && $precheck->has_warnings() ? 'bulk_willprocess_warnings' : 'bulk_willprocess';
                $cells[] = html_writer::span(get_string($key, 'tool_capscheduler'), 'text-success');
            } else {
                $cells[] = html_writer::span(get_string('bulk_willskip', 'tool_capscheduler', $reason), 'text-muted');
            }

            $row = new html_table_row($cells);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $table->data[] = $row;
            $count++;

            // Row for the errors and warnings, hidden until the job is expanded. It has the stripe of its job.
            if ($withprecheck) {
                $table->data[] = self::details_row($detailsid, count($table->head), $stripe);
            }
            $stripe = !$stripe;
        }

        return (object) [
            'html' => html_writer::table($table),
            'count' => $count,
            'processable' => $processable,
        ];
    }

    // ----------------------------------------------------------------------------------------------------------------
    // History.

    /**
     * Get the number of rows shown in expanded details, e.g. the changes of a run in the history.
     *
     * Setting "detailrows" of the plugin; 50 as long as the setting was not saved yet.
     *
     * @return int|null Number of rows, or null for all rows.
     */
    public static function get_detail_limit(): ?int {
        $rows = get_config('tool_capscheduler', 'detailrows');
        if ($rows === false) {
            return 50;
        }
        return (int) $rows > 0 ? (int) $rows : null;
    }

    /**
     * Render the changes of a run as table, for the history page and the expandable rows of the history.
     *
     * Shows a note instead of the table if the changes were deleted at the end
     * of the retention period, or if no changes were logged.
     *
     * @param run $run The run.
     * @param int $offset Number of changes to skip, for paging.
     * @param int|null $limit Maximum number of changes to show, null for all.
     * @return string HTML of the table or the note.
     */
    public static function run_changes(run $run, int $offset, ?int $limit): string {
        global $OUTPUT;

        if ($run->get('detailspurged')) {
            return $OUTPUT->notification(get_string('history_purged', 'tool_capscheduler'), notification::NOTIFY_INFO, false);
        }
        $changes = change::get_for_run($run->get('id'), $offset, (int) $limit);
        if (!$changes) {
            return $OUTPUT->notification(get_string('history_nochanges', 'tool_capscheduler'), notification::NOTIFY_INFO, false);
        }

        $permissions = rule::get_permission_names();
        $results = [
            change::RESULT_CHANGED => ['run_change_changed', ''],
            change::RESULT_UNCHANGED => ['run_change_unchanged', 'text-muted'],
            change::RESULT_SKIPPED => ['run_change_skipped', 'text-muted'],
            change::RESULT_ERROR => ['run_change_error', 'text-danger'],
        ];
        $roles = role_get_names(null, ROLENAME_ALIAS, true);

        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table';
        $table->head = [
            get_string('history_col_target', 'tool_capscheduler'),
            get_string('history_col_role', 'tool_capscheduler'),
            get_string('history_col_capability', 'tool_capscheduler'),
            get_string('history_col_change', 'tool_capscheduler'),
            get_string('bulk_result', 'tool_capscheduler'),
        ];
        $stripe = false;
        foreach ($changes as $change) {
            // Target: name of the course category or course; the context may have been deleted since.
            $context = \context::instance_by_id($change->contextid, IGNORE_MISSING);
            $target = $context
                ? $context->get_context_name(false)
                : get_string('history_targetmissing', 'tool_capscheduler', $change->contextid);

            // Capability: readable name and technical name.
            $capability = s($change->capability);
            if (get_capability_info($change->capability, false)) {
                $capability = get_capability_string($change->capability) . html_writer::empty_tag('br') .
                    html_writer::tag('small', $capability, ['class' => 'text-muted']);
            }

            // Old and new value. An old value of 0 means that there was no override.
            $old = (int) $change->oldpermission === CAP_INHERIT
                ? get_string('notset', 'role')
                : ($permissions[$change->oldpermission] ?? $change->oldpermission);
            $new = $permissions[$change->newpermission] ?? $change->newpermission;

            [$key, $class] = $results[(int) $change->result];
            $result = html_writer::span(get_string($key, 'tool_capscheduler'), $class);
            // Errors in red; the reason of a skipped change (e.g. a conflict when undoing) is only a note.
            if (!empty($change->message)) {
                $class = (int) $change->result === change::RESULT_ERROR ? 'small text-danger' : 'small text-muted';
                $result .= html_writer::div(s($change->message), $class);
            }

            $row = new html_table_row([
                $target,
                $roles[$change->roleid] ?? $change->roleid,
                $capability,
                $old . ' → ' . $new,
                $result,
            ]);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $stripe = !$stripe;
            $table->data[] = $row;
        }
        return html_writer::table($table);
    }

    /**
     * Render the permissions a run changed with what undoing does with them, for the undo page.
     *
     * Shows the current value and the value it is set back to, and whether it
     * is reset or skipped and why.
     *
     * @param stdClass[] $items Items, see {@see undo::get_items()}.
     * @return string HTML of the table.
     */
    public static function undo_items(array $items): string {
        $permissions = rule::get_permission_names();
        $permissions[CAP_INHERIT] = get_string('notset', 'role');
        $roles = role_get_names(null, ROLENAME_ALIAS, true);

        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table';
        $table->head = [
            get_string('history_col_target', 'tool_capscheduler'),
            get_string('history_col_role', 'tool_capscheduler'),
            get_string('history_col_capability', 'tool_capscheduler'),
            get_string('history_col_change', 'tool_capscheduler'),
            get_string('bulk_result', 'tool_capscheduler'),
        ];
        $stripe = false;
        foreach ($items as $item) {
            $target = $item->context
                ? $item->context->get_context_name(false)
                : get_string('history_targetmissing', 'tool_capscheduler', $item->contextid);

            // Capability: readable name and technical name.
            $capability = s($item->capability);
            if (get_capability_info($item->capability, false)) {
                $capability = get_capability_string($item->capability) . html_writer::empty_tag('br') .
                    html_writer::tag('small', $capability, ['class' => 'text-muted']);
            }

            // Current value and the value it is set back to.
            $current = $permissions[$item->current] ?? $item->current;
            $old = $permissions[(int) $item->oldpermission] ?? $item->oldpermission;

            if ($item->status === undo::ITEM_OK) {
                $result = html_writer::span(get_string('undo_willreset', 'tool_capscheduler'), 'text-success');
            } else {
                $result = html_writer::span(get_string('undo_willskip', 'tool_capscheduler'), 'fw-bold text-warning-emphasis') .
                    html_writer::div(s($item->message), 'small');
            }

            $row = new html_table_row([
                $target,
                $roles[$item->roleid] ?? $item->roleid,
                $capability,
                $current . ' → ' . $old,
                $result,
            ]);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $stripe = !$stripe;
            $table->data[] = $row;
        }
        return html_writer::table($table);
    }
}
