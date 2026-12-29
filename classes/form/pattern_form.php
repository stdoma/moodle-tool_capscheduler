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
use tool_capscheduler\local\pattern;

/**
 * Form to add a pattern to a job, see {@see pattern}.
 *
 * For course categories the pattern is always compared with the ID number;
 * for courses the form offers the ID number or the short name. The pattern
 * is checked by the persistent ({@see self::validation()}), so the form
 * shows the same errors as saving would. The job is passed as custom data
 * ('job').
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pattern_form extends \moodleform {
    /**
     * Define the form elements.
     */
    public function definition() {
        $mform = $this->_form;
        /** @var job $job */
        $job = $this->_customdata['job'];
        $fields = pattern::get_field_options((int) $job->get('targetlevel'));

        $mform->addElement('hidden', 'jobid', (int) $job->get('id'));
        $mform->setType('jobid', PARAM_INT);

        // Courses can be compared by ID number or short name, course categories only by ID number.
        if (count($fields) > 1) {
            $mform->addElement('select', 'field', get_string('pattern_field', 'tool_capscheduler'), $fields);
            $mform->addHelpButton('field', 'pattern_field', 'tool_capscheduler');
        } else {
            $mform->addElement('hidden', 'field', pattern::FIELD_IDNUMBER);
        }
        $mform->setType('field', PARAM_ALPHA);

        $mform->addElement('text', 'pattern', get_string('pattern_pattern', 'tool_capscheduler'), ['size' => 40]);
        $mform->setType('pattern', PARAM_TEXT);
        $mform->addRule('pattern', null, 'required', null, 'client');
        $mform->addHelpButton('pattern', 'pattern_pattern', 'tool_capscheduler');

        $this->add_action_buttons(false, get_string('pattern_add', 'tool_capscheduler'));
    }

    /**
     * Check the pattern with the rules of the persistent.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return string[] Errors, keyed by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $result = $this->get_pattern($data)->validate();
        if ($result !== true) {
            foreach ($result as $property => $message) {
                $errors[$property === 'field' ? 'field' : 'pattern'] = (string) $message;
            }
        }
        return $errors;
    }

    /**
     * Get the new pattern from the submitted data, not saved yet.
     *
     * @param array|null $data Submitted data, null to use {@see self::get_data()}.
     * @return pattern|null The pattern, or null if the form was not submitted or is invalid.
     */
    public function get_pattern(?array $data = null): ?pattern {
        if ($data === null) {
            $submitted = $this->get_data();
            if (!$submitted) {
                return null;
            }
            $data = (array) $submitted;
        }
        return new pattern(0, (object) [
            'jobid' => (int) ($data['jobid'] ?? 0),
            'field' => (string) ($data['field'] ?? pattern::FIELD_IDNUMBER),
            'pattern' => trim((string) ($data['pattern'] ?? '')),
        ]);
    }
}
