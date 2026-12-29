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

/**
 * Upload of an iCalendar file with holidays, the first step of the import (holiday_import.php).
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class holiday_upload_form extends \moodleform {
    /**
     * Define the form elements: the file and the buttons in the sticky footer.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('filepicker', 'holidayfile', get_string('holiday_file', 'tool_capscheduler'), null, [
            'accepted_types' => ['.ics'],
        ]);
        $mform->addHelpButton('holidayfile', 'holiday_file', 'tool_capscheduler');
        $mform->addRule('holidayfile', null, 'required');

        $this->add_sticky_action_buttons(true, get_string('continue'));
    }
}
