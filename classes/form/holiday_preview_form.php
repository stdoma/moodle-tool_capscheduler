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

use html_table;
use html_table_row;
use html_writer;
use tool_capscheduler\local\holiday;
use tool_capscheduler\reportbuilder\local\entities\job as job_entity;

/**
 * Preview of the holiday import, the second step of the import (holiday_import.php).
 *
 * Lists the days of the file in a table. For every new day the
 * administrator chooses whether it is considered (checkbox in the first
 * column, default: yes; the checkbox in the column heading selects all).
 * Days on a weekend are marked and not ticked: they do not count anyway, and
 * if they stay unticked, they are not imported.
 * Days that exist already are shown with their current setting, but stay as
 * they are. Notes about entries of the file that were not taken completely
 * are shown above.
 *
 * The checkboxes are plain HTML inside the form, named enabled[<day>]; a
 * hidden field before each sends 0 when it is not ticked. They are read with
 * optional_param_array() in holiday_import.php.
 *
 * Custom data:
 * - parsed: result of {@see holiday::parse_ical()}
 * - existing: whether the days that exist already are considered, keyed by day (YYYYMMDD)
 * - draftid: draft item ID of the uploaded file
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class holiday_preview_form extends \moodleform {
    /**
     * Define the form elements: notes, the table of the days and the buttons in the sticky footer.
     */
    public function definition() {
        $mform = $this->_form;
        $parsed = $this->_customdata['parsed'];
        $existing = $this->_customdata['existing'];

        $mform->addElement('hidden', 'draftid', $this->_customdata['draftid']);
        $mform->setType('draftid', PARAM_INT);

        if ($parsed->warnings) {
            $mform->addElement('html', html_writer::div(
                html_writer::alist($parsed->warnings, ['class' => 'mb-0']),
                'alert alert-warning'
            ));
        }
        if (!array_diff_key($parsed->days, $existing)) {
            $mform->addElement('html', html_writer::div(
                get_string('holiday_import_nonew', 'tool_capscheduler'),
                'alert alert-info'
            ));
        }
        $mform->addElement('html', self::render_table($parsed->days, $existing));

        $this->add_sticky_action_buttons(true, get_string('holiday_import_apply', 'tool_capscheduler'));
    }

    /**
     * Get the label of a day: short weekday and date, so the tables also fit on narrow screens.
     *
     * The format is a string of the plugin, so every language can use its usual short form.
     *
     * @param int $day Day as YYYYMMDD.
     * @return string Label, e.g. "Fr, 01. Jan 2027".
     */
    public static function day_label(int $day): string {
        $format = get_string('holiday_dayformat', 'tool_capscheduler');
        return userdate(holiday::to_time($day), $format, \core_date::get_server_timezone());
    }

    /**
     * Render the table of the days: checkbox, day, name and whether the day is new.
     *
     * @param string[] $days Names keyed by day (YYYYMMDD).
     * @param bool[] $existing Whether the days that exist already are considered, keyed by day.
     * @return string HTML of the table.
     */
    private static function render_table(array $days, array $existing): string {
        $togglegroup = 'tool-capscheduler-holidayimport';
        $label = get_string('holiday_enabled', 'tool_capscheduler');
        $weekendnote = get_string('holiday_weekend', 'tool_capscheduler');

        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table';
        $table->responsive = false;
        $table->head = [
            // Abbreviated on narrow screens, like the column headings of the job list.
            html_writer::checkbox('selectall', 1, false, '', [
                'class' => 'form-check-input me-1',
                'data-action' => 'toggle',
                'data-toggle' => 'toggler',
                'data-togglegroup' => $togglegroup,
                'aria-label' => get_string('selectall'),
            ]) . job_entity::responsive_text('holiday_enabled'),
            get_string('holiday_day', 'tool_capscheduler'),
            get_string('holiday_name', 'tool_capscheduler'),
            get_string('holiday_import_status', 'tool_capscheduler'),
        ];
        $table->colclasses = ['tool-capscheduler-col-select text-center', '', '', ''];

        $stripe = false;
        foreach ($days as $day => $name) {
            $dayname = self::day_label((int) $day);
            $weekend = holiday::is_weekend((int) $day);
            $daycell = $dayname;
            if ($weekend) {
                $daycell = html_writer::span($dayname, 'text-muted') .
                    html_writer::tag('small', $weekendnote, ['class' => 'd-block text-muted']);
            }
            if (array_key_exists($day, $existing)) {
                // Days that exist already keep their setting: shown, but not changeable here.
                $checkbox = html_writer::checkbox('', 1, (bool) $existing[$day], '', [
                    'class' => 'form-check-input',
                    'disabled' => 'disabled',
                    'aria-label' => $label . ': ' . $dayname,
                ]);
                $status = html_writer::span(get_string('holiday_import_isknown', 'tool_capscheduler'), 'text-muted');
            } else {
                $checkbox = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => "enabled[$day]", 'value' => 0]) .
                    html_writer::checkbox("enabled[$day]", 1, !$weekend, '', [
                        'class' => 'form-check-input',
                        'data-action' => 'toggle',
                        'data-toggle' => 'target',
                        'data-togglegroup' => $togglegroup,
                        'aria-label' => $label . ': ' . $dayname,
                    ]);
                $status = get_string('holiday_import_isnew', 'tool_capscheduler');
            }

            $row = new html_table_row([$checkbox, $daycell, s($name), $status]);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $stripe = !$stripe;
            $table->data[] = $row;
        }
        return html_writer::table($table);
    }
}
