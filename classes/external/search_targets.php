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
use tool_capscheduler\local\access;
use tool_capscheduler\local\target;

/**
 * Web service to search course categories or courses for the targets of a job.
 *
 * Used by the search field of the target form. The search itself is done by
 * {@see target::search()}; this class only checks the parameters and the
 * permission and returns the results in the format of the web service.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_targets extends external_api {
    /**
     * Describe the parameters of the web service.
     *
     * @return external_function_parameters Parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'jobid' => new external_value(PARAM_INT, 'ID of the job'),
            'query' => new external_value(PARAM_TEXT, 'Search text: name, ID number or ID'),
        ]);
    }

    /**
     * Search course categories or courses that can be added as targets to the job.
     *
     * @param int $jobid ID of the job.
     * @param string $query Search text.
     * @return array Results and whether there are more, see {@see self::execute_returns()}.
     */
    public static function execute(int $jobid, string $query): array {
        ['jobid' => $jobid, 'query' => $query] = self::validate_parameters(
            self::execute_parameters(),
            ['jobid' => $jobid, 'query' => $query]
        );
        $context = context_system::instance();
        self::validate_context($context);
        require_capability(access::CAPABILITY_VIEW, $context);
        // Only needed to add targets, which only site administrators may do.
        access::require_manage();

        $result = target::search($jobid, $query);
        return [
            'targets' => array_map(fn($target) => (array) $target, $result['targets']),
            'overflow' => $result['overflow'],
        ];
    }

    /**
     * Describe the return value of the web service.
     *
     * @return external_single_structure Return value.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'targets' => new external_multiple_structure(
                new external_single_structure([
                    'contextid' => new external_value(PARAM_INT, 'Context ID of the course category or course'),
                    'name' => new external_value(PARAM_TEXT, 'Name, for course categories with their path'),
                    'idnumberpath' => new external_value(PARAM_TEXT, 'Path of ID numbers, empty if there are none'),
                ])
            ),
            'overflow' => new external_value(PARAM_BOOL, 'Whether there are more results than returned'),
        ]);
    }
}
