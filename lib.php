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
 * Callbacks of the capability scheduler for Moodle core.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Map the icons of the plugin to Font Awesome icons.
 *
 * Moodle core has no icons for a history and for undoing a run, so the
 * plugin defines its own: new pix_icon('history', '', 'tool_capscheduler')
 * shows the clock with an arrow of Font Awesome in themes that use Font
 * Awesome, like Boost; new pix_icon('undo', '', 'tool_capscheduler') the
 * arrow turning left.
 *
 * @return string[] Font Awesome classes, keyed by "component:icon".
 */
function tool_capscheduler_get_fontawesome_icon_map(): array {
    return [
        'tool_capscheduler:history' => 'fa-clock-rotate-left',
        'tool_capscheduler:undo' => 'fa-rotate-left',
    ];
}

/**
 * Render the changes of a run for an expandable row of the history (fragment API).
 *
 * Called by amd/src/expandable_rows.js when a run in the history is
 * expanded, so the changes are only loaded when they are needed. Shows as
 * many changes as set in the setting "detailrows"; if there are more, a link
 * leads to the history page of the run with all changes.
 *
 * @param array $args Arguments of the fragment: context and id of the run.
 * @return string HTML of the changes.
 */
function tool_capscheduler_output_fragment_run_changes(array $args): string {
    require_capability('tool/capscheduler:view', context_system::instance());

    $run = new \tool_capscheduler\local\run(clean_param($args['id'] ?? 0, PARAM_INT));
    $limit = \tool_capscheduler\local\page_helper::get_detail_limit();
    $html = \tool_capscheduler\local\page_helper::run_changes($run, 0, $limit);

    // No link once the changes were deleted at the end of the retention period, only the note.
    $total = $run->get('detailspurged') ? 0 : $run->get_change_count();
    if ($limit !== null && $total > $limit) {
        $url = new moodle_url('/admin/tool/capscheduler/history.php', [
            'jobid' => $run->get('jobid'),
            'runid' => $run->get('id'),
        ]);
        $html .= html_writer::link($url, get_string('history_showall', 'tool_capscheduler', $total));
    }
    return $html;
}

/**
 * Render the errors and warnings of the precheck of a job, for an expandable row of a confirmation page (fragment API).
 *
 * Called by amd/src/expandable_rows.js when a job on the confirmation page
 * for running or activating (run.php, bulk.php) is expanded. The precheck
 * runs again, so the result is up to date. Shows as many errors and warnings
 * as set in the setting "detailrows"; if there are more, a link leads to the
 * precheck page with all of them.
 *
 * @param array $args Arguments of the fragment: context and id of the job.
 * @return string HTML of the errors and warnings.
 */
function tool_capscheduler_output_fragment_precheck_problems(array $args): string {
    require_capability('tool/capscheduler:view', context_system::instance());

    $job = new \tool_capscheduler\local\job(clean_param($args['id'] ?? 0, PARAM_INT));
    $limit = \tool_capscheduler\local\page_helper::get_detail_limit();
    return \tool_capscheduler\local\page_helper::precheck_problems(new \tool_capscheduler\local\precheck($job), $limit);
}
