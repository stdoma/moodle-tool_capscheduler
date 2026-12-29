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
use html_table_cell;
use html_table_row;
use html_writer;
use stdClass;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job;

/**
 * Preview of the import, the second step of the import (import.php).
 *
 * Shows every job of the file with what was found on this site: targets,
 * rules and schedule, with errors and warnings. For every job without errors
 * the administrator chooses whether to import it and into which folder:
 * no folder, an existing folder, or a new folder with the name from the
 * file if there is no folder of this name yet.
 *
 * The sticky footer shows the number of selected jobs; the import button is
 * enabled while at least one job is selected (amd/src/bulk_actions.js).
 *
 * Custom data:
 * - analyses: analysis per job, from {@see \tool_capscheduler\local\import::analyse()}
 * - draftid: draft item ID of the uploaded file
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_preview_form extends \moodleform {
    /**
     * Define the form elements: one section per job and the buttons in the sticky footer.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'draftid', $this->_customdata['draftid']);
        $mform->setType('draftid', PARAM_INT);

        $folders = folder::get_options();
        foreach ($this->_customdata['analyses'] as $index => $analysis) {
            $name = $analysis->name !== '' ? s($analysis->name) : get_string('import_noname', 'tool_capscheduler');
            $mform->addElement('header', 'job' . $index, $name);
            $mform->setExpanded('job' . $index);
            $mform->addElement('html', self::render_details($analysis));
            if ($analysis->errors) {
                continue;
            }

            $mform->addElement(
                'advcheckbox',
                "import[$index]",
                get_string('import_job', 'tool_capscheduler'),
                get_string('import_job_text', 'tool_capscheduler')
            );
            $mform->setDefault("import[$index]", 1);

            // Folder: none, a new folder with the name from the file, or an existing folder.
            $options = [0 => get_string('job_folder_none', 'tool_capscheduler')];
            if ($analysis->folder && !$analysis->folderid) {
                $options['new'] = get_string('import_folder_new', 'tool_capscheduler', s($analysis->folder['name']));
            }
            $options += $folders;
            $mform->addElement('select', "folders[$index]", get_string('job_folder', 'tool_capscheduler'), $options);
            $mform->setType("folders[$index]", PARAM_ALPHANUM);
            $mform->setDefault("folders[$index]", $analysis->folderid ?? ($analysis->folder ? 'new' : 0));
            $mform->hideIf("folders[$index]", "import[$index]", 'notchecked');
        }

        // Buttons in the sticky footer: number of selected jobs, import and cancel. Without JavaScript,
        // the number shows the jobs selected by default.
        $selected = count(array_filter($this->_customdata['analyses'], fn(stdClass $analysis): bool => !$analysis->errors));
        $count = html_writer::span(get_string('bulk_count', 'tool_capscheduler', $selected), 'me-3', ['data-region' => 'count']);
        $buttons = [
            $mform->createElement('static', 'count', '', $count),
            $mform->createElement('submit', 'submitbutton', get_string('import_job', 'tool_capscheduler'), [
                'data-region' => 'apply',
            ]),
            $mform->createElement('cancel'),
        ];
        $mform->addGroup($buttons, 'buttonar', '', ' ', false);
        $mform->closeHeaderBefore('buttonar');
        $mform->set_sticky_footer('buttonar');
    }

    /**
     * Render what was found for a job: errors, warnings, targets, rules and schedule.
     *
     * @param stdClass $analysis Analysis of the job.
     * @return string HTML of the details.
     */
    private static function render_details(stdClass $analysis): string {
        $html = '';
        if ($analysis->errors) {
            $html .= html_writer::div(html_writer::alist($analysis->errors, ['class' => 'mb-0']), 'alert alert-danger');
            return $html;
        }
        if ($analysis->warnings) {
            $html .= html_writer::div(html_writer::alist($analysis->warnings, ['class' => 'mb-0']), 'alert alert-warning');
        }

        $notfound = ' – ' . get_string('import_notfound', 'tool_capscheduler');
        $targets = [];
        foreach ($analysis->targets as $target) {
            $targets[] = $target->contextid ? s($target->label) : html_writer::span(s($target->label) . $notfound, 'text-danger');
        }
        $unusablepattern = ' – ' . get_string('import_pattern_unusable', 'tool_capscheduler');
        foreach ($analysis->patterns ?? [] as $pattern) {
            $label = get_string('pattern_short', 'tool_capscheduler', $pattern->label);
            $targets[] = $pattern->field ? s($label) : html_writer::span(s($label) . $unusablepattern, 'text-danger');
        }
        $unusable = ' – ' . get_string('import_rule_unusable', 'tool_capscheduler');
        $rules = [];
        foreach ($analysis->rules as $rule) {
            $rules[] = $rule->roleid ? s($rule->label) : html_writer::span(s($rule->label) . $unusable, 'text-danger');
        }

        $table = new html_table();
        $table->attributes['class'] = 'generaltable tool-capscheduler-table';
        $rows = [
            get_string('targets', 'tool_capscheduler') => $targets ? html_writer::alist($targets, ['class' => 'mb-0']) : '-',
            get_string('rules', 'tool_capscheduler') => $rules ? html_writer::alist($rules, ['class' => 'mb-0']) : '-',
            get_string('job_schedule', 'tool_capscheduler') => self::schedule_text($analysis),
        ];
        $stripe = false;
        foreach ($rows as $label => $content) {
            $header = new html_table_cell($label);
            $header->header = true;
            $row = new html_table_row([$header, $content]);
            if ($stripe) {
                $row->attributes['class'] = 'tool-capscheduler-stripe';
            }
            $stripe = !$stripe;
            $table->data[] = $row;
        }
        return $html . html_writer::table($table);
    }

    /**
     * Describe the schedule of a job of the file.
     *
     * @param stdClass $analysis Analysis of the job.
     * @return string Type of the schedule with interval or run times.
     */
    private static function schedule_text(stdClass $analysis): string {
        $record = $analysis->record;
        $timezone = \core_date::get_server_timezone();
        switch ((int) $record->scheduletype) {
            case job::SCHEDULE_INTERVAL:
                $time = (int) $record->intervaltime;
                $text = get_string('job_schedule_everyndays', 'tool_capscheduler', (object) [
                    'days' => (int) $record->intervaldays,
                    'time' => sprintf('%02d:%02d', intdiv($time, HOURSECS), intdiv($time % HOURSECS, MINSECS)),
                ]);
                $format = get_string('strftimedatefullshort', 'core_langconfig');
                $start = userdate($record->startdate, $format, $timezone);
                $text .= ' · ' . get_string('job_startdate', 'tool_capscheduler') . ': ' . $start;
                if ($record->enddate) {
                    $end = userdate($record->enddate, $format, $timezone);
                    $text .= ' · ' . get_string('job_enddate', 'tool_capscheduler') . ': ' . $end;
                }
                return $text;
            case job::SCHEDULE_LIST:
                $format = get_string('strftimedatetimeshort', 'core_langconfig');
                $runtimes = array_map(fn(int $runtime): string => userdate($runtime, $format, $timezone), $analysis->runtimes);
                $text = get_string('job_scheduletype_list', 'tool_capscheduler');
                return $runtimes ? $text . ': ' . implode(', ', $runtimes) : $text;
            default:
                return get_string('job_scheduletype_none', 'tool_capscheduler');
        }
    }
}
