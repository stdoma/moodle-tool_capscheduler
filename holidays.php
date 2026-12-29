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
 * List of the holidays: no pre-warnings are sent on these days.
 *
 * Every day is shown as considered or ignored. Like jobs, a day is switched
 * with an icon in its row (consider / ignore) or several days at once with
 * the selection in the first column and the action in the sticky footer
 * (consider, ignore, delete). Days are also deleted one by one with an
 * icon. New days are added by hand (holiday_edit.php) or imported from an
 * iCalendar file (holiday_import.php). Days in the past are deleted by the
 * nightly clean-up.
 *
 * Users who are no site administrators only see the list, without
 * selection, actions and buttons; requests to change it are rejected
 * ({@see \tool_capscheduler\local\access}).
 *
 * Parameters:
 * - year: show only the days of this year (optional, 0 = all)
 * - delete: ID of a day to delete (optional)
 * - enable, disable: ID of a day to consider or ignore, with sesskey (optional)
 * - bulkaction (enable, disable, delete), holidayids: action on the selected days (optional)
 * - confirm: whether a deletion is confirmed (optional)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_capscheduler\form\holiday_preview_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\holiday;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\reportbuilder\local\entities\job as job_entity;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$year = optional_param('year', 0, PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$enable = optional_param('enable', 0, PARAM_INT);
$disable = optional_param('disable', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$bulkaction = optional_param('bulkaction', '', PARAM_ALPHA);
$holidayids = optional_param_array('holidayids', [], PARAM_INT);

$url = new moodle_url('/admin/tool/capscheduler/holidays.php', $year ? ['year' => $year] : []);
admin_externalpage_setup('tool_capscheduler_holidays', '', null, $url);

$title = get_string('holidays', 'tool_capscheduler');
$PAGE->set_title($title);

// Only site administrators can change the holidays, the others can only view them.
$readonly = !access::can_manage();
if ($readonly && ($enable || $disable || $delete || $bulkaction !== '')) {
    access::require_manage();
}

// Consider or ignore a single day.
if ($enable || $disable) {
    require_sesskey();
    holiday::set_enabled_multiple([$enable ?: $disable], (bool) $enable);
    redirect($url, get_string('holiday_updated', 'tool_capscheduler'), null, notification::NOTIFY_SUCCESS);
}

// Delete a single day (confirmed in a modal, or on a page of its own without JavaScript).
if ($delete) {
    $holiday = new holiday($delete);
    if ($confirm && confirm_sesskey()) {
        $holiday->delete();
        redirect($url, get_string('holiday_deleted', 'tool_capscheduler'), null, notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('holiday_deleteconfirm', 'tool_capscheduler', holiday_preview_form::day_label((int) $holiday->get('day'))),
        new moodle_url($url, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    die();
}

// Consider or ignore the selected days.
if (($bulkaction === 'enable' || $bulkaction === 'disable') && $holidayids) {
    require_sesskey();
    $count = holiday::set_enabled_multiple($holidayids, $bulkaction === 'enable');
    redirect($url, get_string('holiday_bulkupdated', 'tool_capscheduler', $count), null, notification::NOTIFY_SUCCESS);
}

// Delete the selected days (confirmed in a modal, or on a page of its own without JavaScript).
if ($bulkaction === 'delete' && $holidayids) {
    require_sesskey();
    if ($confirm) {
        $count = holiday::delete_multiple($holidayids);
        redirect($url, get_string('holiday_bulkdeleted', 'tool_capscheduler', $count), null, notification::NOTIFY_SUCCESS);
    }
    $params = ['bulkaction' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()];
    foreach (array_values($holidayids) as $index => $holidayid) {
        $params['holidayids[' . $index . ']'] = $holidayid;
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->confirm(
        get_string('holiday_bulkdeleteconfirm', 'tool_capscheduler', (object) ['count' => count($holidayids)]),
        new moodle_url($url, $params),
        $url
    );
    echo $OUTPUT->footer();
    die();
}

$holidays = holiday::get_records([], 'day');
$years = [];
foreach ($holidays as $holiday) {
    $years[intdiv((int) $holiday->get('day'), 10000)] = intdiv((int) $holiday->get('day'), 10000);
}
if ($year) {
    $holidays = array_filter($holidays, fn(holiday $holiday): bool => intdiv((int) $holiday->get('day'), 10000) === $year);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('holidays_intro', 'tool_capscheduler'));

// Toolbar: add and import (not when read-only), filter by year.
$toolbar = '';
if (!$readonly) {
    $toolbar .= html_writer::link(
        new moodle_url('/admin/tool/capscheduler/holiday_edit.php'),
        get_string('holiday_add', 'tool_capscheduler'),
        ['class' => 'btn btn-secondary me-2']
    ) . html_writer::link(
        new moodle_url('/admin/tool/capscheduler/holiday_import.php'),
        get_string('holiday_import', 'tool_capscheduler'),
        ['class' => 'btn btn-secondary me-2']
    );
}
if ($years) {
    $toolbar .= $OUTPUT->single_select(
        new moodle_url('/admin/tool/capscheduler/holidays.php'),
        'year',
        [0 => get_string('holiday_allyears', 'tool_capscheduler')] + $years,
        $year,
        null,
        null,
        ['label' => get_string('holiday_year', 'tool_capscheduler'), 'class' => 'd-inline-block']
    );
}
echo html_writer::div($toolbar, 'd-flex flex-wrap align-items-center mb-3');

if (!$holidays) {
    echo $OUTPUT->notification(get_string('holidays_none', 'tool_capscheduler'), notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    die();
}

// Table of the days: selection, day, name, considered, actions. Days on a weekend are shown muted: they
// do not count anyway. When read-only, the first and the last column are left out.
$togglegroup = 'tool-capscheduler-holidays';
$table = new html_table();
$table->attributes['class'] = 'generaltable tool-capscheduler-table';
$table->responsive = false;
$table->head = [
    html_writer::checkbox('selectall', 1, false, '', [
        'class' => 'form-check-input',
        'data-action' => 'toggle',
        'data-toggle' => 'toggler',
        'data-togglegroup' => $togglegroup,
        'aria-label' => get_string('selectall'),
    ]),
    get_string('holiday_day', 'tool_capscheduler'),
    get_string('holiday_name', 'tool_capscheduler'),
    // Abbreviated on narrow screens, like the column headings of the job list.
    job_entity::responsive_text('holiday_enabled'),
    get_string('actions'),
];
$table->colclasses = ['tool-capscheduler-col-select', '', '', 'text-center', 'tool-capscheduler-col-actions'];
if ($readonly) {
    $table->head = array_slice($table->head, 1, 3);
    $table->colclasses = array_slice($table->colclasses, 1, 3);
}

$stripe = false;
foreach ($holidays as $holiday) {
    $id = (int) $holiday->get('id');
    $day = (int) $holiday->get('day');
    $enabled = (bool) $holiday->get('enabled');
    $dayname = holiday_preview_form::day_label($day);
    $label = $dayname;
    if (holiday::is_weekend($day)) {
        $label = html_writer::span($label, 'text-muted') . html_writer::tag(
            'small',
            get_string('holiday_weekend', 'tool_capscheduler'),
            ['class' => 'd-block text-muted']
        );
    }

    $select = html_writer::checkbox('holidayids[]', $id, false, '', [
        'class' => 'form-check-input',
        'data-action' => 'toggle',
        'data-toggle' => 'target',
        'data-togglegroup' => $togglegroup,
        'aria-label' => get_string('selectitem', 'core', $dayname),
    ]);

    // Shown like the status of a job; switched with the icon in the actions column.
    $status = html_writer::span(get_string($enabled ? 'yes' : 'no'), 'badge ' . ($enabled ? 'bg-success' : 'bg-secondary'));

    // Consider or ignore (like activate or deactivate a job), and delete.
    $togglekey = $enabled ? 'holiday_disable' : 'holiday_enable';
    $toggle = html_writer::link(
        new moodle_url($url, [($enabled ? 'disable' : 'enable') => $id, 'sesskey' => sesskey()]),
        $OUTPUT->pix_icon($enabled ? 't/show' : 't/hide', get_string($togglekey, 'tool_capscheduler'))
    );
    $actions = $toggle . ' ' . page_helper::delete_link(
        new moodle_url($url, ['delete' => $id]),
        new moodle_url($url, ['delete' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        'holiday_deleteconfirm',
        $dayname
    );

    $cells = [$select, $label, s($holiday->get('name')), $status, $actions];
    $row = new html_table_row($readonly ? array_slice($cells, 1, 3) : $cells);
    if ($stripe) {
        $row->attributes['class'] = 'tool-capscheduler-stripe';
    }
    $stripe = !$stripe;
    $table->data[] = $row;
}

if ($readonly) {
    echo html_writer::table($table);
    echo $OUTPUT->footer();
    die();
}

// Form around the table for the actions on the selected days.
echo html_writer::start_tag('form', [
    'id' => 'tool-capscheduler-holidays-form',
    'method' => 'post',
    'action' => $url->out(false),
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 0]);
echo html_writer::table($table);

// Actions on the selected days in the sticky footer, inside the form, so they also work without JavaScript;
// the footer is then shown below the table. With JavaScript, the button is enabled as soon as a day and an
// action are selected; only deleting asks for confirmation (amd/src/bulk_delete.js).
$options = html_writer::tag('option', get_string('bulk_choose', 'tool_capscheduler'), ['value' => '']);
foreach (['enable' => 'holiday_enable', 'disable' => 'holiday_disable'] as $value => $key) {
    $options .= html_writer::tag('option', get_string($key, 'tool_capscheduler'), ['value' => $value]);
}
$options .= html_writer::tag('option', get_string('delete'), ['value' => 'delete']);
$content = html_writer::span(get_string('bulk_count', 'tool_capscheduler', 0), 'me-3', ['data-region' => 'count']) .
    html_writer::label(
        get_string('holiday_withselected', 'tool_capscheduler'),
        'tool-capscheduler-holidays-bulkaction',
        true,
        ['class' => 'me-2']
    ) .
    html_writer::tag('select', $options, [
        'name' => 'bulkaction',
        'id' => 'tool-capscheduler-holidays-bulkaction',
        'class' => 'form-select w-auto me-2',
    ]) .
    html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('bulk_apply', 'tool_capscheduler'),
        'data-region' => 'apply',
    ]);
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->render(new \core\output\sticky_footer(
    html_writer::div($content, 'd-flex align-items-center'),
    'justify-content-start'
));
echo html_writer::end_tag('form');

$PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
$PAGE->requires->js_call_amd('tool_capscheduler/bulk_actions', 'init', [
    'tool-capscheduler-holidays-form',
    'input[name="holidayids[]"]',
    false,
]);
$PAGE->requires->js_call_amd('tool_capscheduler/bulk_delete', 'init', [
    'tool-capscheduler-holidays-form',
    'holiday_bulkdeleteconfirm',
]);

echo $OUTPUT->footer();
