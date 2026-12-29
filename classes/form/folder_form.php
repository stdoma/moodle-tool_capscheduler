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

use tool_capscheduler\local\folder;

/**
 * Form to create or edit a folder.
 *
 * Based on {@see \core\form\persistent}, like the job form: the form fills
 * itself from an existing folder, maps the editor field to
 * description/descriptionformat and shows the validation errors of
 * {@see folder} next to the fields. The sort order is set automatically.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class folder_form extends \core\form\persistent {
    /** @var string Persistent class this form is based on. */
    protected static $persistentclass = folder::class;

    /**
     * Define the form elements.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('folder_name', 'tool_capscheduler'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('editor', 'description', get_string('folder_description', 'tool_capscheduler'));
        $mform->setType('description', PARAM_RAW);

        $this->add_sticky_action_buttons();
    }
}
