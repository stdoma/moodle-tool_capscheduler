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

use stdClass;

/**
 * Upcoming runs of the jobs, for the page "Upcoming runs" (upcoming.php).
 *
 * Lists every run time of every job in a period from now on, not only the
 * next run: a daily job appears once per day. The run times are calculated
 * with {@see job::calculate_nextrun()}, like the scheduled task does, so the
 * list matches the real runs. Active and inactive jobs are included, so the
 * page can show both; archived jobs and jobs without schedule never run and
 * are left out.
 *
 * For active jobs with pre-warnings, the time of the pre-warning is given as
 * well ({@see prewarning::get_warntime()}); inactive jobs get no pre-warning.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upcoming {
    /** @var int[] Periods that can be chosen on the page, in days. */
    const PERIODS = [7, 30, 90];

    /** @var int Period shown when none is chosen, in days. */
    const DEFAULT_PERIOD = 30;

    /** @var string[] Filters by the state of the job that can be chosen on the page. */
    const FILTERS = ['all', 'active', 'inactive'];

    /** @var string Filter shown when none is chosen. */
    const DEFAULT_FILTER = 'active';

    /** @var int Most run times of one job in a period, in case of a very short interval. */
    const MAX_PER_JOB = 500;

    // ----------------------------------------------------------------------------------------------------------------
    // Run times.

    /**
     * Get all run times of the jobs in a period from now on.
     *
     * Every run time has:
     * - time: the run time (Unix timestamp)
     * - day: the day of the run time as YYYYMMDD, in the timezone of the site, see {@see holiday::day_of()}
     * - job: the job
     * - active: whether the job is active
     * - warntime: time of the pre-warning (Unix timestamp), null if none is sent
     *
     * @param int $now The current time.
     * @param int $days Length of the period in days.
     * @return stdClass[] Run times, the earliest first; at the same time ordered by the name of the job.
     */
    public static function get_runs(int $now, int $days): array {
        $until = $now + $days * DAYSECS;
        $runs = [];
        $jobs = job::get_records_select('archived = 0 AND scheduletype <> ?', [job::SCHEDULE_NONE]);
        foreach ($jobs as $job) {
            $active = (bool) $job->get('enabled');
            $warns = $active && prewarning::is_enabled($job);
            $time = $job->calculate_nextrun($now);
            $count = 0;
            while ($time !== null && $time <= $until && $count < self::MAX_PER_JOB) {
                $runs[] = (object) [
                    'time' => $time,
                    'day' => holiday::day_of($time),
                    'job' => $job,
                    'active' => $active,
                    'warntime' => $warns ? prewarning::get_warntime($time) : null,
                ];
                $time = $job->calculate_nextrun($time);
                $count++;
            }
        }

        usort($runs, function (stdClass $a, stdClass $b): int {
            return [$a->time, \core_text::strtolower($a->job->get('name'))]
                <=> [$b->time, \core_text::strtolower($b->job->get('name'))];
        });
        return $runs;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Choices of the page.

    /**
     * Check whether a run time is shown with the chosen period and filter.
     *
     * Used by the page for the first view; afterwards amd/src/upcoming.js
     * applies the same rules in the browser, without loading the page again.
     *
     * @param stdClass $run A run time, see {@see self::get_runs()}.
     * @param int $now The current time.
     * @param int $days Chosen period in days.
     * @param string $filter Chosen filter, one of {@see self::FILTERS}.
     * @return bool True if the run time is shown.
     */
    public static function is_shown(stdClass $run, int $now, int $days, string $filter): bool {
        if ($run->time > $now + $days * DAYSECS) {
            return false;
        }
        return $filter === 'all' || ($filter === 'active') === $run->active;
    }
}
