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

namespace tool_capscheduler\form;

use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\target;

/**
 * Form to add several targets to a job at once.
 *
 * Depending on the target level of the job, the search field offers course
 * categories or courses. The search runs on the server (web service
 * tool_capscheduler_search_targets, module tool_capscheduler/target_search)
 * and finds categories by name, ID number and ID, courses by full name,
 * short name, ID number and ID. Categories and courses the job already
 * contains are not offered again.
 *
 * The values of the field are context IDs, so {@see self::get_contextids()}
 * can return them directly. The job is passed as custom data ('job').
 *
 * This is a plain moodleform and not a persistent form, because one
 * submission creates several targets.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class target_form extends \moodleform {
    /** @var int Maximum number of search results, see {@see target::search()}. */
    const SEARCH_LIMIT = 50;

    /**
     * Define the form elements.
     */
    public function definition() {
        $mform = $this->_form;
        /** @var job $job */
        $job = $this->_customdata['job'];
        $jobid = (int) $job->get('id');
        $coursecat = ((int) $job->get('targetlevel') === CONTEXT_COURSECAT);

        $mform->addElement('hidden', 'jobid', $jobid);
        $mform->setType('jobid', PARAM_INT);

        // Search field. The job ID and the text for too many results are passed to the AMD module as data attributes.
        $mform->addElement(
            'autocomplete',
            'contextids',
            get_string($coursecat ? 'target_categories' : 'target_courses', 'tool_capscheduler'),
            [],
            [
                'multiple' => true,
                'ajax' => 'tool_capscheduler/target_search',
                'placeholder' => get_string('search'),
                'valuehtmlcallback' => function ($contextid) use ($jobid) {
                    $target = new target(0, (object) ['jobid' => $jobid, 'contextid' => (int) $contextid]);
                    return page_helper::target_name($target->get_display_name(), $target->get_idnumber_path());
                },
                'data-jobid' => $jobid,
                'data-overflow' => get_string('target_search_overflow', 'tool_capscheduler', self::SEARCH_LIMIT),
            ]
        );
        $mform->setType('contextids', PARAM_INT);
        $mform->addRule('contextids', null, 'required', null, 'client');
        $mform->addHelpButton('contextids', 'target_search', 'tool_capscheduler');

        if ($coursecat) {
            $mform->addElement('static', 'inheritance', '', get_string('target_inheritance', 'tool_capscheduler'));
        }

        $this->add_action_buttons(false, get_string('target_add', 'tool_capscheduler'));
    }

    /**
     * Get the contexts of the selected categories or courses.
     *
     * The contexts are checked again when the targets are saved (level of the
     * job, context exists), see {@see target::add_to_job()}.
     *
     * @return int[] Context IDs, empty if the form was not submitted or is invalid.
     */
    public function get_contextids(): array {
        $data = $this->get_data();
        if (!$data || empty($data->contextids)) {
            return [];
        }
        return array_map('intval', (array) $data->contextids);
    }
}
