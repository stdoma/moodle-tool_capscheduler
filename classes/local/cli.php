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

use core_text;

/**
 * Output of the command line script cli/run_job.php.
 *
 * Builds the texts the script prints: the list of the jobs and the result of
 * a precheck. The script itself only reads the options, asks for
 * confirmation and runs the job, so the output can be tested here.
 *
 * All texts are plain text. Names and messages that the pages show as HTML
 * are converted with {@see html_to_text()}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cli {
    /** @var int Exit code: done without problems. */
    const EXIT_OK = 0;

    /** @var int Exit code: invalid options, or the job does not exist or is archived. */
    const EXIT_INVALID = 1;

    /** @var int Exit code: the precheck found errors, or the run did not succeed. */
    const EXIT_FAILED = 2;

    // ----------------------------------------------------------------------------------------------------------------
    // Job list.

    /**
     * Get the list of the jobs that are not archived, as table.
     *
     * Columns: ID, status, next run, name and folder. The jobs are ordered by
     * name, like on the job list.
     *
     * @return string The table, or a note if there are no jobs.
     */
    public static function get_job_list(): string {
        $jobs = job::get_records(['archived' => 0], 'name');
        if (!$jobs) {
            return get_string('cli_nojobs', 'tool_capscheduler');
        }

        $folders = [];
        foreach (folder::get_records() as $folder) {
            $folders[(int) $folder->get('id')] = self::text(format_string($folder->get('name')));
        }
        $format = get_string('strftimedatetimeshort', 'core_langconfig');
        $rows = [];
        foreach ($jobs as $job) {
            $nextrun = $job->get('nextrun');
            $rows[] = [
                $job->get('id'),
                get_string($job->get('enabled') ? 'job_status_active' : 'job_status_inactive', 'tool_capscheduler'),
                $nextrun ? userdate($nextrun, $format, \core_date::get_server_timezone()) : '-',
                self::text(format_string($job->get('name'))),
                $folders[(int) $job->get('folderid')] ?? '',
            ];
        }
        return self::format_table([
            'ID',
            get_string('job_status', 'tool_capscheduler'),
            get_string('job_nextrun', 'tool_capscheduler'),
            get_string('job_name', 'tool_capscheduler'),
            get_string('job_folder', 'tool_capscheduler'),
        ], $rows);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Precheck.

    /**
     * Get the result of a precheck as text.
     *
     * First the counts in one line, then the errors of the job as a whole,
     * then one block per combination of target and rule: status, target,
     * role, capability, current and new value, and the messages below.
     *
     * @param precheck $precheck The precheck.
     * @param bool $all True for all combinations, false only for those with errors or warnings.
     * @return string The result.
     */
    public static function get_precheck_report(precheck $precheck, bool $all): string {
        $job = $precheck->get_job();
        $title = self::text(format_string($job->get('name'))) . ' (ID ' . $job->get('id') . ')';
        $lines = [get_string('precheck_title', 'tool_capscheduler', $title)];

        // Counts in one line; errors of the job as a whole count as errors, like on the pages.
        $counts = $precheck->get_counts();
        $counts[precheck::STATUS_ERROR] += count($precheck->get_job_errors());
        $parts = [];
        foreach (self::get_status_names('precheck_filter_') as $status => $label) {
            $parts[] = $label . ': ' . $counts[$status];
        }
        $lines[] = implode(' · ', $parts);

        foreach ($precheck->get_job_errors() as $error) {
            $lines[] = '';
            $lines[] = '[' . get_string('precheck_status_error', 'tool_capscheduler') . '] ' . self::text($error);
        }

        // One block per combination; the status first, so problems can be found with grep.
        $statusnames = self::get_status_names('precheck_status_');
        $permissions = rule::get_permission_names();
        foreach ($precheck->get_items() as $item) {
            if (!$all && $item->status !== precheck::STATUS_ERROR && $item->status !== precheck::STATUS_WARNING) {
                continue;
            }
            $current = $permissions[$item->current ?? CAP_INHERIT];
            $lines[] = '';
            $lines[] = '[' . $statusnames[$item->status] . '] ' . self::text($item->contextname) . ' | ' .
                self::text($item->rolename) . ' | ' . $item->capability . ' | ' . $current . ' -> ' . $permissions[$item->target];
            foreach ($item->messages as $message) {
                $lines[] = '    - ' . self::text($message);
            }
        }
        return implode("\n", $lines);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Get the names of the precheck results, the most severe first.
     *
     * @param string $prefix Prefix of the strings: precheck_filter_ (plural) or precheck_status_ (singular).
     * @return string[] Names, keyed by the precheck::STATUS_* constants.
     */
    private static function get_status_names(string $prefix): array {
        $names = [
            precheck::STATUS_ERROR => 'error',
            precheck::STATUS_WARNING => 'warning',
            precheck::STATUS_UNCHANGED => 'unchanged',
            precheck::STATUS_OK => 'ok',
        ];
        foreach ($names as $status => $name) {
            $names[$status] = get_string($prefix . $name, 'tool_capscheduler');
        }
        return $names;
    }

    /**
     * Format rows as a table with columns of equal width, separated by two spaces.
     *
     * @param string[] $head Headings of the columns.
     * @param array[] $rows Rows, each with one value per column.
     * @return string The table, the headings underlined with dashes.
     */
    public static function format_table(array $head, array $rows): string {
        $widths = array_map(fn($value): int => core_text::strlen((string) $value), $head);
        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $value) {
                $widths[$i] = max($widths[$i], core_text::strlen((string) $value));
            }
        }
        $line = function (array $values) use ($widths): string {
            $cells = [];
            foreach (array_values($values) as $i => $value) {
                $value = (string) $value;
                $cells[] = $value . str_repeat(' ', $widths[$i] - core_text::strlen($value));
            }
            return rtrim(implode('  ', $cells));
        };

        $lines = [$line($head), $line(array_map(fn(int $width): string => str_repeat('-', $width), $widths))];
        foreach ($rows as $row) {
            $lines[] = $line($row);
        }
        return implode("\n", $lines);
    }

    /**
     * Convert a text that may contain HTML, e.g. a formatted name or a message, to plain text.
     *
     * @param string $html The text.
     * @return string Plain text in one line.
     */
    public static function text(string $html): string {
        return trim(preg_replace('/\s+/u', ' ', html_to_text($html, 0, false)));
    }
}
