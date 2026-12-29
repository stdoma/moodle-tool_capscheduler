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

namespace tool_capscheduler\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tool_capscheduler\local\job;
use tool_capscheduler\local\precheck;

/**
 * Web service to get a short summary of the precheck of a job.
 *
 * Used by the activation dialogue of the job list: before a job is activated,
 * the dialogue shows how many errors, warnings, unchanged and ok results the
 * precheck found. The precheck itself is done by {@see precheck}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class precheck_summary extends external_api {
    /**
     * Describe the parameters of the web service.
     *
     * @return external_function_parameters Parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'jobid' => new external_value(PARAM_INT, 'ID of the job'),
        ]);
    }

    /**
     * Run the precheck of a job and return the number of results per status.
     *
     * @param int $jobid ID of the job.
     * @return array Numbers and errors of the job as a whole, see {@see self::execute_returns()}.
     */
    public static function execute(int $jobid): array {
        ['jobid' => $jobid] = self::validate_parameters(self::execute_parameters(), ['jobid' => $jobid]);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/capscheduler:view', $context);

        $precheck = new precheck(new job($jobid));
        $counts = $precheck->get_counts();
        return [
            'errors' => $counts[precheck::STATUS_ERROR],
            'warnings' => $counts[precheck::STATUS_WARNING],
            'unchanged' => $counts[precheck::STATUS_UNCHANGED],
            'ok' => $counts[precheck::STATUS_OK],
            'joberrors' => $precheck->get_job_errors(),
        ];
    }

    /**
     * Describe the return value of the web service.
     *
     * @return external_single_structure Return value.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'errors' => new external_value(PARAM_INT, 'Number of results with errors'),
            'warnings' => new external_value(PARAM_INT, 'Number of results with warnings'),
            'unchanged' => new external_value(PARAM_INT, 'Number of results that change nothing'),
            'ok' => new external_value(PARAM_INT, 'Number of results without problems'),
            'joberrors' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Error of the job as a whole, e.g. that it has no targets')
            ),
        ]);
    }
}
