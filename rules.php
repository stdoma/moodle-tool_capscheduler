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
 * Rules of a job of the capability scheduler.
 *
 * Shows all capabilities that can be overridden at the target level of the
 * job, for one role, in a table like the Moodle permissions page: grouped by
 * component, with one radio button per permission. "No change" means that the
 * job does not touch this capability. Saving creates, updates or removes the
 * rules of the selected role. Every change deactivates the job.
 *
 * A filter above the table (JavaScript module tool_capscheduler/rule_filter)
 * hides rows by search text or shows only capabilities with a rule. The column
 * headings stay visible while scrolling, and the save button sits in the
 * sticky footer.
 *
 * Rules of an archived job, and of every job for users who are no site
 * administrators, are only shown: the radio buttons are disabled, there is
 * no save button, and requests to change them are rejected.
 *
 * Parameters:
 * - jobid: the job (required)
 * - roleid: the role whose rules are shown (optional, default: student role)
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_capscheduler\event\rules_updated;
use tool_capscheduler\local\access;
use tool_capscheduler\local\job;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\rule;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$jobid = required_param('jobid', PARAM_INT);
$roleid = optional_param('roleid', 0, PARAM_INT);
// Filter "only capabilities with a rule", kept after saving, see below.
$rulesonly = optional_param('rulesonly', 0, PARAM_BOOL);

$baseurl = new moodle_url('/admin/tool/capscheduler/rules.php', ['jobid' => $jobid]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $baseurl);

$job = new job($jobid);
// Reverse jobs have entries instead of targets and rules.
if ($job->is_reverse()) {
    redirect(new moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $jobid]));
}
$wasenabled = (bool) $job->get('enabled');
$readonly = access::is_readonly($job);

// Role selection: default is the student role, otherwise the first role.
$roles = role_get_names(null, ROLENAME_ALIAS, true);
if (!isset($roles[$roleid])) {
    $studentid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
    $roleid = isset($roles[$studentid]) ? $studentid : (int) array_key_first($roles);
}
$pageurl = new moodle_url($baseurl, ['roleid' => $roleid]);
$PAGE->set_url($pageurl);

$capabilities = rule::get_capabilities((int) $job->get('targetlevel'));

// Archived jobs, and all jobs for users who are no site administrators, can only be viewed. The persistents
// reject changes of archived jobs anyway, this stops the request earlier and says why.
if ($readonly && data_submitted()) {
    access::require_change($job);
}

// Save the rules of the selected role.
if (data_submitted() && confirm_sesskey()) {
    // The radio buttons are named perm[<capability id>], because array keys may not contain "/" or ":".
    $submitted = optional_param_array('perm', [], PARAM_ALPHANUMEXT);
    $permissions = [];
    foreach ($submitted as $capabilityid => $value) {
        if (!isset($capabilities[$capabilityid]) || ($value !== 'none' && !is_numeric($value))) {
            continue;
        }
        $permissions[$capabilities[$capabilityid]->name] = ($value === 'none') ? null : (int) $value;
    }
    $changed = rule::save_for_role($jobid, $roleid, $permissions);
    if ($changed) {
        rules_updated::create_for_job($jobid, ['roleid' => $roleid, 'changed' => $changed])->trigger();
    }

    // Save stays on the page, "Save and return" goes back to the job list. When staying, the filter
    // "only capabilities with a rule" is kept, as long as the role still has at least one rule.
    $target = $pageurl;
    if ($rulesonly && rule::count_records(['jobid' => $jobid, 'roleid' => $roleid])) {
        $target = new moodle_url($pageurl, ['rulesonly' => 1]);
    }
    if (optional_param('saveandreturn', 0, PARAM_BOOL)) {
        $target = page_helper::job_list_url($job);
    }
    page_helper::redirect_after_change($target, $jobid, $wasenabled, get_string('rule_saved', 'tool_capscheduler'));
}

$title = get_string('rules_title', 'tool_capscheduler', format_string($job->get('name')));
$PAGE->set_title($title);
$PAGE->navbar->add($title);
$PAGE->requires->js_call_amd('tool_capscheduler/rule_filter', 'init');

echo $OUTPUT->header();
echo page_helper::noscript_sticky_footer();
echo page_helper::job_navigation($jobid, 'rules');
echo $OUTPUT->heading($title);
echo page_helper::archived_notice($job);
// The names of the permissions come from Moodle, so the explanation uses the names of the site's language.
echo html_writer::tag('p', get_string('rule_intro', 'tool_capscheduler', (object) [
    'inherit' => get_string('inherit', 'role'),
    'prohibit' => get_string('prohibit', 'role'),
]));

// Role selector. Roles that already have rules show their number of rules.
$counts = $DB->get_records_sql_menu(
    'SELECT roleid, COUNT(1) FROM {tool_capscheduler_rule} WHERE jobid = :jobid GROUP BY roleid',
    ['jobid' => $jobid]
);
$roleoptions = [];
foreach ($roles as $id => $name) {
    $roleoptions[$id] = empty($counts[$id]) ? $name : $name . ' (' . $counts[$id] . ')';
}
echo html_writer::div(
    $OUTPUT->single_select($baseurl, 'roleid', $roleoptions, $roleid, null, null, [
        'label' => get_string('rule_role', 'tool_capscheduler'),
    ]),
    'mb-3'
);

// Filter: search text and "only capabilities with a rule". Works in the browser only, see rule_filter.js.
// The checkbox belongs to the form (attribute "form"), so it is sent when saving and stays set afterwards,
// as long as the role has rules.
echo html_writer::div(
    html_writer::label(get_string('rule_filter', 'tool_capscheduler'), 'tool-capscheduler-rule-filter', true, ['class' => 'me-2']) .
    html_writer::empty_tag('input', [
        'type' => 'search',
        'id' => 'tool-capscheduler-rule-filter',
        'class' => 'form-control w-auto me-3',
        'placeholder' => get_string('rule_filter_placeholder', 'tool_capscheduler'),
        'data-region' => 'tool_capscheduler-rule-filter',
    ]) .
    html_writer::div(
        html_writer::empty_tag('input', [
            'type' => 'checkbox',
            'id' => 'tool-capscheduler-rule-filter-rulesonly',
            'name' => 'rulesonly',
            'value' => 1,
            'form' => 'tool-capscheduler-rules-form',
            'class' => 'form-check-input',
            'data-region' => 'tool_capscheduler-rule-filter-rulesonly',
        ] + ($rulesonly && !empty($counts[$roleid]) ? ['checked' => 'checked'] : [])) .
        html_writer::label(
            get_string('rule_filter_rulesonly', 'tool_capscheduler'),
            'tool-capscheduler-rule-filter-rulesonly',
            true,
            ['class' => 'form-check-label']
        ),
        'form-check'
    ),
    'mb-3 d-flex flex-wrap align-items-center'
);

// Values from the role definition (system context). Not set there means "Inherit".
$systemvalues = $DB->get_records_menu(
    'role_capabilities',
    ['roleid' => $roleid, 'contextid' => context_system::instance()->id],
    '',
    'capability, permission'
);
echo html_writer::tag('p', get_string('rule_systemvalue_legend', 'tool_capscheduler'), ['class' => 'text-muted small']);

// Current rules of the selected role: permission keyed by capability name.
$current = [];
foreach (rule::get_records(['jobid' => $jobid, 'roleid' => $roleid]) as $item) {
    $current[$item->get('capability')] = (int) $item->get('permission');
}

// Columns: "No change" and the four Moodle permissions. Keys are the radio button values.
$choices = ['none' => get_string('rule_nochange', 'tool_capscheduler')];
foreach (rule::get_permission_names() as $value => $name) {
    $choices[(string) $value] = $name;
}

$table = new html_table();
$table->head = array_merge([get_string('rule_capability', 'tool_capscheduler')], array_values($choices));
$table->attributes['class'] = 'generaltable table-sm tool-capscheduler-table tool-capscheduler-rules';
// No responsive wrapper: it would be a scroll container of its own and break the sticky column headings.
$table->responsive = false;
$component = null;
foreach ($capabilities as $capability) {
    // Heading row whenever a new component starts, like on the Moodle permissions page.
    if ($capability->component !== $component) {
        $component = $capability->component;
        $componentname = get_component_string($capability->component, $capability->contextlevel);
        $cell = new html_table_cell(html_writer::tag('strong', $componentname));
        $cell->colspan = count($choices) + 1;
        $headingrow = new html_table_row([$cell]);
        $headingrow->attributes['data-type'] = 'component';
        $table->data[] = $headingrow;
    }

    $selected = array_key_exists($capability->name, $current) ? (string) $current[$capability->name] : 'none';
    $systemvalue = (string) ($systemvalues[$capability->name] ?? CAP_INHERIT);
    $cells = [
        get_capability_string($capability->name) . html_writer::empty_tag('br') .
            html_writer::tag('small', s($capability->name), ['class' => 'text-muted']),
    ];

    foreach ($choices as $value => $label) {
        $attributes = [
            'type' => 'radio',
            'name' => 'perm[' . $capability->id . ']',
            'value' => $value,
            'aria-label' => $label,
        ];
        // Numeric array keys become integers in PHP, so compare as strings.
        if ((string) $value === $selected) {
            $attributes['checked'] = 'checked';
        }
        // Read-only jobs can only be viewed.
        if ($readonly) {
            $attributes['disabled'] = 'disabled';
        }

        $cell = html_writer::empty_tag('input', $attributes);
        // Mark the value the role has in its definition, so changes against it are easy to see.
        if ((string) $value === $systemvalue) {
            $cell .= html_writer::tag('small', get_string('rule_systemvalue', 'tool_capscheduler'), [
                'class' => 'd-block text-muted',
            ]);
        }
        $cells[] = $cell;
    }

    $row = new html_table_row($cells);
    // Data for the filter: text to search in (readable name, capability, component) and whether a rule exists.
    $row->attributes['data-search'] = core_text::strtolower(
        get_capability_string($capability->name) . ' ' . $capability->name . ' ' . $componentname
    );
    // Rows with a rule are highlighted in yellow via data-rule (see styles.css), the filter uses it as well.
    $row->attributes['data-rule'] = ($selected !== 'none') ? '1' : '0';
    $table->data[] = $row;
}

// The form gets an ID, so the save button in the sticky footer can submit it from outside.
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $pageurl->out(false),
    'id' => 'tool-capscheduler-rules-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
// The table scrolls in its own container, so the column headings stay visible independent of the theme.
echo html_writer::div(html_writer::table($table), 'tool-capscheduler-rules-container');
echo html_writer::end_tag('form');

// Buttons in the sticky footer at the bottom of the window, always visible while scrolling.
// Read-only jobs have no buttons, they can only be viewed.
if (!$readonly) {
    $buttons = html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-primary',
        'value' => get_string('savechanges'),
        'form' => 'tool-capscheduler-rules-form',
    ]) . html_writer::tag('button', get_string('savechangesandreturn'), [
        'type' => 'submit',
        'class' => 'btn btn-secondary ms-2',
        'name' => 'saveandreturn',
        'value' => 1,
        'form' => 'tool-capscheduler-rules-form',
    ]);
    echo $OUTPUT->render(new \core\output\sticky_footer($buttons, 'justify-content-start'));
}

echo $OUTPUT->footer();
