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
 * Upcoming runs of the jobs of the capability scheduler.
 *
 * Lists every run time of the jobs in the next days, grouped by day, with the
 * time, the job, its schedule, the time of the pre-warning and the result of
 * the precheck at this moment. Weekends and considered holidays are marked in
 * the heading of their day, as no pre-warnings are sent on them.
 *
 * Two groups of buttons above the table choose the period (7, 30 or 90 days)
 * and which jobs are shown (all, active, inactive). The page always contains
 * the run times of 90 days for all jobs; with JavaScript, the buttons only
 * show or hide rows (amd/src/upcoming.js) and the results of the precheck are
 * loaded afterwards, all jobs in one request. Without JavaScript, the buttons
 * are links that load the page with the choice, and the precheck column links
 * to the precheck of the job.
 *
 * Parameters:
 * - days: period in days, one of upcoming::PERIODS (optional, default 30)
 * - show: which jobs, one of upcoming::FILTERS (optional, default active)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\local\folder;
use tool_capscheduler\local\holiday;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\upcoming;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$days = optional_param('days', upcoming::DEFAULT_PERIOD, PARAM_INT);
if (!in_array($days, upcoming::PERIODS, true)) {
    $days = upcoming::DEFAULT_PERIOD;
}
$filter = optional_param('show', upcoming::DEFAULT_FILTER, PARAM_ALPHA);
if (!in_array($filter, upcoming::FILTERS, true)) {
    $filter = upcoming::DEFAULT_FILTER;
}

$url = new moodle_url('/admin/tool/capscheduler/upcoming.php');
admin_externalpage_setup('tool_capscheduler_upcoming', '', null, new moodle_url($url, ['days' => $days, 'show' => $filter]));

$title = get_string('upcoming', 'tool_capscheduler');
$PAGE->set_title($title);

// All run times of the longest period; the shorter periods and the filter only hide rows.
$now = time();
$runs = upcoming::get_runs($now, max(upcoming::PERIODS));
$PAGE->requires->js_call_amd('tool_capscheduler/upcoming', 'init', ['tool-capscheduler-upcoming', $now]);

echo $OUTPUT->header();
echo html_writer::div(
    page_helper::back_button(new moodle_url('/admin/tool/capscheduler/index.php')),
    'mb-3'
);
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('upcoming_intro', 'tool_capscheduler'));

// Choice of the period and of the jobs: groups of buttons. They are links, so they work without JavaScript;
// with JavaScript, amd/src/upcoming.js handles the click without loading the page again.
$buttons = function (string $name, string $label, array $options, $current) use ($url, $days, $filter): string {
    $links = '';
    foreach ($options as $value => $text) {
        $params = ['days' => $days, 'show' => $filter, $name => $value];
        $active = ((string) $value === (string) $current);
        $links .= html_writer::link(new moodle_url($url, $params), $text, [
            'class' => 'btn btn-outline-secondary' . ($active ? ' active' : ''),
            'aria-current' => $active ? 'true' : 'false',
            'data-filter' => $name,
            'data-value' => $value,
        ]);
    }
    return html_writer::div($links, 'btn-group me-3 mb-2', [
        'role' => 'group',
        'aria-label' => $label,
    ]);
};
$periods = [];
foreach (upcoming::PERIODS as $period) {
    $periods[$period] = get_string('upcoming_days', 'tool_capscheduler', $period);
}
$filters = [];
foreach (upcoming::FILTERS as $option) {
    $filters[$option] = get_string('upcoming_filter_' . $option, 'tool_capscheduler');
}
echo html_writer::div(
    $buttons('days', get_string('upcoming_period', 'tool_capscheduler'), $periods, $days) .
        $buttons('show', get_string('upcoming_show', 'tool_capscheduler'), $filters, $filter),
    'd-flex flex-wrap mb-3',
    ['data-region' => 'filters', 'data-days' => $days, 'data-show' => $filter]
);

// Shown when no run time matches the choice; amd/src/upcoming.js shows or hides it as well.
$shown = array_filter($runs, fn(stdClass $run): bool => upcoming::is_shown($run, $now, $days, $filter));
$showndays = array_flip(array_column($shown, 'day'));
echo html_writer::div(
    $OUTPUT->notification(get_string('upcoming_none', 'tool_capscheduler'), 'info', false),
    $shown ? 'd-none' : '',
    ['data-region' => 'none']
);

// Table of the run times, grouped by day: a heading row per day, then one row per run time. All run times
// are in the table; those that do not match the choice are hidden (class d-none), so JavaScript can show
// them again. The stripes start again under every heading and only count the visible rows.
$foldernames = [];
foreach (folder::get_records() as $folder) {
    $foldernames[(int) $folder->get('id')] = format_string($folder->get('name'));
}
$timezone = core_date::get_server_timezone();
$timeformat = get_string('strftimetime', 'core_langconfig');
$table = new html_table();
$table->id = 'tool-capscheduler-upcoming';
$table->attributes['class'] = 'generaltable tool-capscheduler-table' . ($shown ? '' : ' d-none');
$table->head = [
    get_string('upcoming_time', 'tool_capscheduler'),
    get_string('upcoming_job', 'tool_capscheduler'),
    get_string('job_schedule', 'tool_capscheduler'),
    get_string('job_warnmode', 'tool_capscheduler'),
    get_string('upcoming_precheck', 'tool_capscheduler'),
];
$day = null;
$stripe = false;
foreach ($runs as $run) {
    $job = $run->job;
    $visible = upcoming::is_shown($run, $now, $days, $filter);

    // Heading row of a new day, with a note for weekends and considered holidays.
    if ($run->day !== $day) {
        $day = $run->day;
        $label = userdate($run->time, get_string('strftimedaydate', 'core_langconfig'), $timezone);
        if (holiday::is_weekend($day)) {
            $label .= ' · ' . get_string('upcoming_weekend', 'tool_capscheduler');
        } else if (holiday::is_holiday($run->time)) {
            $label .= ' · ' . get_string('upcoming_holiday', 'tool_capscheduler');
        }
        $cell = new html_table_cell(s($label));
        $cell->colspan = 5;
        $row = new html_table_row([$cell]);
        $hidden = isset($showndays[$day]) ? '' : ' d-none';
        $row->attributes = ['class' => 'tool-capscheduler-group' . $hidden, 'data-day' => $day, 'data-group' => 1];
        $table->data[] = $row;
        $stripe = false;
    }

    // Job: link to the job, the folder below it, and a badge for inactive jobs.
    $jobcell = html_writer::link(
        new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $job->get('id')]),
        format_string($job->get('name'))
    );
    if (!$run->active) {
        $jobcell .= ' ' . html_writer::span(get_string('job_status_inactive', 'tool_capscheduler'), 'badge bg-secondary');
    }
    if ($job->get('folderid') && isset($foldernames[(int) $job->get('folderid')])) {
        $jobcell .= html_writer::div($foldernames[(int) $job->get('folderid')], 'small text-muted');
    }

    // Pre-warning: its time, "passed" if it is in the past, or "none".
    if ($run->warntime === null) {
        $warning = html_writer::span(get_string('upcoming_nowarning', 'tool_capscheduler'), 'text-muted');
    } else {
        $warning = userdate($run->warntime, get_string('strftimedatetimeshort', 'core_langconfig'), $timezone);
        if ($run->warntime <= $now) {
            $warning .= ' ' . html_writer::span(get_string('upcoming_warnpast', 'tool_capscheduler'), 'small text-muted');
        }
    }

    // Precheck: a link to the precheck of the job; amd/src/upcoming.js replaces it with the result.
    $precheckurl = new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $job->get('id')]);
    $precheck = html_writer::span(
        html_writer::link($precheckurl, get_string('precheck_show', 'tool_capscheduler')),
        '',
        ['data-precheck-jobid' => $job->get('id'), 'data-url' => $precheckurl->out(false)]
    );

    $row = new html_table_row([
        userdate($run->time, $timeformat, $timezone),
        $jobcell,
        s(page_helper::schedule_rhythm($job)),
        $warning,
        $precheck,
    ]);
    $classes = [];
    if (!$visible) {
        $classes[] = 'd-none';
    } else {
        if ($stripe) {
            $classes[] = 'tool-capscheduler-stripe';
        }
        $stripe = !$stripe;
    }
    if (!$run->active) {
        $classes[] = 'text-muted';
    }
    $row->attributes = [
        'class' => implode(' ', $classes),
        'data-day' => $run->day,
        'data-time' => $run->time,
        'data-active' => (int) $run->active,
    ];
    $table->data[] = $row;
}
echo html_writer::table($table);

echo $OUTPUT->footer();
