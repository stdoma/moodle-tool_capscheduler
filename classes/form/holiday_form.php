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

use tool_capscheduler\local\holiday;

/**
 * Adding a holiday by hand (holiday_edit.php).
 *
 * The day is chosen with a date selector; it must not exist yet. A day
 * added by hand is always considered; this can be changed in the list.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class holiday_form extends \moodleform {
    /**
     * Define the form elements: day, name and the buttons in the sticky footer.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('date_selector', 'day', get_string('holiday_day', 'tool_capscheduler'), [
            'timezone' => \core_date::get_server_timezone(),
        ]);
        $mform->addElement('text', 'name', get_string('holiday_name', 'tool_capscheduler'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255);

        $this->add_sticky_action_buttons(true, get_string('holiday_add', 'tool_capscheduler'));
    }

    /**
     * Validate the day: it must not exist yet and must not be in the past.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors, keyed by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $day = holiday::day_of((int) $data['day']);
        if ($day < holiday::day_of(time())) {
            $errors['day'] = get_string('error_holidaypast', 'tool_capscheduler');
        } else if (holiday::record_exists_select('day = ?', [$day])) {
            $errors['day'] = get_string('error_holidayexists', 'tool_capscheduler');
        }
        return $errors;
    }
}
