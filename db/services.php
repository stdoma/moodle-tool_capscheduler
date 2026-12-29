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
 * Web services of the capability scheduler.
 *
 * The functions are only used by the pages of the plugin via AJAX ('ajax' => true).
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'tool_capscheduler_precheck_summary' => [
        'classname' => \tool_capscheduler\external\precheck_summary::class,
        'description' => 'Get the number of precheck results per status for a job.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tool/capscheduler:view',
    ],
    'tool_capscheduler_search_targets' => [
        'classname' => \tool_capscheduler\external\search_targets::class,
        'description' => 'Search course categories or courses that can be added as targets to a job.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tool/capscheduler:view',
    ],
];
