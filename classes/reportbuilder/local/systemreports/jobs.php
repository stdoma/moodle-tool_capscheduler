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

namespace tool_capscheduler\reportbuilder\local\systemreports;

use core\output\action_menu;
use core\output\action_menu\link_secondary;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\column;
use core_reportbuilder\system_report;
use html_writer;
use lang_string;
use moodle_url;
use pix_icon;
use stdClass;
use tool_capscheduler\local\access;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\reportbuilder\local\entities\job;

/**
 * Job list of the capability scheduler as system report.
 *
 * The same report is used for the tab "Jobs" and the tab "Archive"; the
 * parameter "archived" (0 or 1) selects which jobs are shown and which
 * actions are offered.
 *
 * The frequent actions are shown as icons in a column of their own, so they
 * are visible at a glance; the less frequent ones are in a menu with three
 * dots at the end of the column. The icons are those of Moodle core, plus the
 * history icon of the plugin (see lib.php), so they take their colours from the theme.
 *
 * The first column holds a checkbox per row, for the actions on several jobs
 * at once in the sticky footer of index.php.
 *
 * Users who can only view the jobs ({@see access}) get only the icons to view
 * them and the export, see {@see self::render_view_actions()}.
 *
 * The folder is the first column. Its name is only shown when it changes
 * from one row to the next, and that row gets a stronger line above it. With
 * the default sorting by folder, the jobs of a folder therefore appear as a
 * group. A click on the folder name sets the folder filter of the report.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jobs extends system_report {
    /** @var int|null Folder of the previous row (0 for no folder), null before the first row. */
    private ?int $previousfolderid = null;

    /** @var bool Whether the row being rendered is the first row of a folder group. */
    private bool $groupstart = false;

    /**
     * Set up the report: main table, entity, condition, columns and filters.
     */
    protected function initialise(): void {
        $entity = new job();
        $jobalias = $entity->get_table_alias('tool_capscheduler_job');

        $this->set_main_table('tool_capscheduler_job', $jobalias);
        $this->add_entity($entity);

        // Jobs or archive, depending on the tab.
        $this->add_base_condition_simple("{$jobalias}.archived", $this->is_archive() ? 1 : 0);

        // Checkbox per row for the actions on several jobs. Moodle shows it as first column, not sortable.
        $this->add_base_fields("{$jobalias}.id, {$jobalias}.name");
        $this->set_checkbox_toggleall(static function (stdClass $row): array {
            return [$row->id, get_string('job_select', 'tool_capscheduler', format_string($row->name))];
        });

        $this->add_columns_from_entities([
            'job:folder',
            'job:name',
            'job:targetlevel',
            'job:targets',
            'job:rules',
            'job:schedule',
            'job:enabled',
        ]);
        // The folder is shown once per group and links to the folder filter, see render_folder_cell().
        $this->get_column('job:folder')->add_callback(function ($value, stdClass $row): string {
            return $this->render_folder_cell($row);
        });
        $this->add_actions_column($jobalias);
        $this->set_initial_sort_column('job:folder', SORT_ASC);

        $this->add_filters_from_entities([
            'job:name',
            'job:folder',
            'job:targetlevel',
            'job:scheduletype',
            'job:enabled',
        ]);
    }

    /**
     * Only users who may view the jobs can see the report.
     *
     * @return bool True if the current user can see the report.
     */
    protected function can_view(): bool {
        return access::can_view();
    }

    /**
     * Name of the report.
     *
     * @return string Name.
     */
    public static function get_name(): string {
        return get_string('report_jobs', 'tool_capscheduler');
    }

    /**
     * CSS class of a row: the first row of a folder group is marked.
     *
     * Moodle formats the cells of a row before it asks for the class of the
     * row, so the folder cell has already found out whether a new group starts.
     *
     * @param stdClass $row Raw data of the row.
     * @return string CSS class, or an empty string.
     */
    public function get_row_class(stdClass $row): string {
        return $this->groupstart ? 'tool-capscheduler-groupstart' : '';
    }

    /**
     * Whether the report shows the archive.
     *
     * @return bool True for the archive tab.
     */
    private function is_archive(): bool {
        return (bool) $this->get_parameter('archived', 0, PARAM_INT);
    }

    /**
     * Add the column with the action icons.
     *
     * The column also loads the number of targets and rules, because a job can
     * only be activated if it has at least one of each, and for reverse jobs
     * the number of entries instead.
     *
     * @param string $jobalias Alias of the job table.
     */
    private function add_actions_column(string $jobalias): void {
        $targetalias = database::generate_alias();
        $patternalias = database::generate_alias();
        $rulealias = database::generate_alias();
        $reversealias = database::generate_alias();
        $archive = $this->is_archive();
        $manage = access::can_manage();

        $this->add_column(new column(
            'actions',
            new lang_string('actions'),
            'job'
        ))
            ->set_type(column::TYPE_INTEGER)
            ->set_is_sortable(false)
            ->add_field("{$jobalias}.id", 'id')
            ->add_field("{$jobalias}.enabled", 'enabled')
            ->add_field("{$jobalias}.name", 'name')
            ->add_field("{$jobalias}.reverseofjobid", 'reverseofjobid')
            ->add_field(
                "(SELECT COUNT(1) FROM {tool_capscheduler_reverse} {$reversealias} WHERE {$reversealias}.jobid = {$jobalias}.id)",
                'entrycount'
            )
            // Targets and patterns together: a job can run with either of them.
            ->add_field(
                "(SELECT COUNT(1) FROM {tool_capscheduler_target} {$targetalias} WHERE {$targetalias}.jobid = {$jobalias}.id)" .
                " + (SELECT COUNT(1) FROM {tool_capscheduler_pattern} {$patternalias}" .
                " WHERE {$patternalias}.jobid = {$jobalias}.id)",
                'targetcount'
            )
            ->add_field(
                "(SELECT COUNT(1) FROM {tool_capscheduler_rule} {$rulealias} WHERE {$rulealias}.jobid = {$jobalias}.id)",
                'rulecount'
            )
            ->add_callback(static function (?int $id, stdClass $row) use ($archive, $manage): string {
                if (!$manage) {
                    $icons = self::render_view_actions($row, $archive);
                } else {
                    $icons = $archive ? self::render_archive_actions($row) : self::render_job_actions($row);
                }
                return html_writer::div($icons, 'd-flex flex-nowrap align-items-center tool-capscheduler-actions');
            });
    }

    /**
     * Render the folder cell of a row.
     *
     * The folder is only shown when it differs from the folder of the row
     * before; otherwise the cell stays empty. The name links to the job list
     * with the folder filter set (index.php, parameter folder; -1 for jobs
     * without folder).
     *
     * @param stdClass $row Values of the folder column: folderid, foldername and the folder description.
     * @return string HTML of the cell.
     */
    private function render_folder_cell(stdClass $row): string {
        global $OUTPUT;

        $folderid = (int) ($row->folderid ?? 0);
        $this->groupstart = ($folderid !== $this->previousfolderid);
        $this->previousfolderid = $folderid;
        if (!$this->groupstart) {
            return '';
        }

        $params = ['folder' => $folderid ?: -1];
        if ($this->is_archive()) {
            $params['archived'] = 1;
        }
        $url = new moodle_url('/admin/tool/capscheduler/index.php', $params);
        $title = ['title' => get_string('job_folder_filter', 'tool_capscheduler')];

        if (!$folderid) {
            return html_writer::link($url, get_string('job_folder_none', 'tool_capscheduler'), $title + ['class' => 'text-muted']);
        }
        // The folder icon is part of the link, so icon and name are one element in the colour of links.
        $name = format_string($row->foldername);
        return html_writer::link($url, $OUTPUT->pix_icon('i/folder', '') . $name, $title) .
            page_helper::description_icon($name, $row->folderdescription, (int) $row->folderdescriptionformat);
    }

    /**
     * Action icons of a job in the tab "Jobs".
     *
     * On wide screens all main actions are icons, the less frequent ones are
     * in the menu. On narrower screens the icons move into the menu step by
     * step, see {@see self::responsive_icon()}:
     * - below 1400 px: precheck, history and activate/deactivate,
     * - below 992 px: targets and rules (entries of a reverse job) as well.
     * Editing always stays an icon. Reverse jobs have no export and duplicate.
     *
     * @param stdClass $row Row with id, name, enabled, reverseofjobid, targetcount, rulecount and entrycount.
     * @return string HTML of the icons.
     */
    private static function render_job_actions(stdClass $row): string {
        $id = (int) $row->id;
        $name = format_string($row->name);
        $actionurl = new moodle_url('/admin/tool/capscheduler/index.php', ['id' => $id, 'sesskey' => sesskey()]);

        // Actions that are icons on wide screens and menu entries on narrow ones, in the order of the icons.
        // Targets and rules, or the entries of a reverse job.
        $responsive = array_merge(self::content_actions($row), [
            [
                'url' => new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $id]),
                'icon' => 'i/outcomes',
                'label' => get_string('precheck', 'tool_capscheduler'),
                'breakpoint' => 'xxl',
            ],
            [
                'url' => new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $id]),
                'icon' => 'history',
                'component' => 'tool_capscheduler',
                'label' => get_string('history', 'tool_capscheduler'),
                'breakpoint' => 'xxl',
            ],
        ]);

        // Activate or deactivate. Activating needs a target, a rule and an upcoming run, see job::can_activate().
        // Activating shows the result of the precheck first, see activate_job.js and index.php; the menu entry
        // has the same data attributes, so it opens the same dialogue.
        if ($row->enabled) {
            $responsive[] = [
                'url' => new moodle_url($actionurl, ['action' => 'deactivate']),
                'icon' => 't/show',
                'label' => get_string('job_deactivate', 'tool_capscheduler'),
                'confirm' => ['job_deactivate', 'job_deactivateconfirm', $name],
                'breakpoint' => 'xxl',
            ];
        } else if ((new \tool_capscheduler\local\job($id))->can_activate()) {
            $url = new moodle_url($actionurl, ['action' => 'activate']);
            $responsive[] = [
                'url' => $url,
                'icon' => 't/hide',
                'label' => get_string('job_activate', 'tool_capscheduler'),
                'attributes' => self::activate_attributes($id, $name, $url),
                'breakpoint' => 'xxl',
            ];
        } else {
            $responsive[] = [
                'icon' => 't/hide',
                'label' => get_string('job_activate', 'tool_capscheduler'),
                'disabled' => get_string('job_activate_requirements', 'tool_capscheduler'),
                'breakpoint' => 'xxl',
            ];
        }

        $icons = [self::action_link(
            new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $id]),
            't/edit',
            get_string('edit')
        )];
        foreach ($responsive as $entry) {
            $icons[] = self::responsive_icon($entry);
        }

        // Less frequent actions, always in the menu. Running opens a page with the result of the precheck first.
        // Reverse jobs can neither be exported nor duplicated: their entries belong to one run of their original.
        $reverse = $row->reverseofjobid !== null;
        $hascontent = $reverse ? $row->entrycount : $row->targetcount && $row->rulecount;
        $missing = get_string($reverse ? 'reverse_run_missing' : 'job_run_missing', 'tool_capscheduler');
        $menu = [
            [
                'url' => new moodle_url('/admin/tool/capscheduler/run.php', ['id' => $id]),
                'icon' => 't/play',
                'label' => get_string('job_run', 'tool_capscheduler'),
                'disabled' => $hascontent ? null : $missing,
            ],
        ];
        if (!$reverse) {
            $menu[] = [
                'url' => new moodle_url('/admin/tool/capscheduler/export.php', ['id' => $id, 'sesskey' => sesskey()]),
                'icon' => 't/download',
                'label' => get_string('job_export', 'tool_capscheduler'),
            ];
            $menu[] = [
                'url' => new moodle_url($actionurl, ['action' => 'duplicate']),
                'icon' => 't/copy',
                'label' => get_string('job_duplicate', 'tool_capscheduler'),
                'confirm' => ['job_duplicate', 'job_duplicateconfirm', $name],
            ];
        }
        $menu[] = [
            'url' => new moodle_url($actionurl, ['action' => 'archive']),
            'icon' => 'i/backup',
            'label' => get_string('job_archive', 'tool_capscheduler'),
            'confirm' => ['job_archive', 'job_archiveconfirm', $name],
        ];
        $icons[] = self::action_menu(array_merge($responsive, $menu));

        return implode('', $icons);
    }

    /**
     * Action icons of a job in the tab "Archive".
     *
     * Archived jobs can only be viewed: the job, its targets, rules and history
     * open read-only. Besides that, the job can be exported, restored or
     * deleted; these actions are in the menu. As in the tab "Jobs", the icons
     * move into the menu on narrower screens: the history below 1400 px,
     * targets and rules below 992 px. Viewing always stays an icon.
     *
     * @param stdClass $row Row with id, name and reverseofjobid of the job.
     * @return string HTML of the icons.
     */
    private static function render_archive_actions(stdClass $row): string {
        $id = (int) $row->id;
        $name = format_string($row->name);
        $actionurl = new moodle_url('/admin/tool/capscheduler/index.php', [
            'id' => $id,
            'sesskey' => sesskey(),
            'archived' => 1,
        ]);

        $responsive = array_merge(self::content_actions($row), [
            [
                'url' => new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $id]),
                'icon' => 'history',
                'component' => 'tool_capscheduler',
                'label' => get_string('history', 'tool_capscheduler'),
                'breakpoint' => 'xxl',
            ],
        ]);

        $icons = [self::action_link(
            new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $id]),
            't/preview',
            get_string('job_view', 'tool_capscheduler')
        )];
        foreach ($responsive as $entry) {
            $icons[] = self::responsive_icon($entry);
        }

        // Export (not for reverse jobs), restore and delete always in the menu.
        $menu = [];
        if ($row->reverseofjobid === null) {
            $menu[] = [
                'url' => new moodle_url('/admin/tool/capscheduler/export.php', ['id' => $id, 'sesskey' => sesskey()]),
                'icon' => 't/download',
                'label' => get_string('job_export', 'tool_capscheduler'),
            ];
        }
        $icons[] = self::action_menu(array_merge($responsive, $menu, [
            [
                'url' => new moodle_url($actionurl, ['action' => 'restore']),
                'icon' => 'i/restore',
                'label' => get_string('job_restore', 'tool_capscheduler'),
            ],
            [
                'url' => new moodle_url($actionurl, ['action' => 'delete']),
                'icon' => 't/delete',
                'label' => get_string('job_delete', 'tool_capscheduler'),
                'confirm' => ['job_delete', 'job_deleteconfirm', $name],
            ],
        ]));

        return implode('', $icons);
    }

    /**
     * Action icons of a job for users who can only view the jobs, in both tabs.
     *
     * Everything opens read-only: the job, its targets and rules (or the
     * entries of a reverse job), the precheck (not for archived jobs) and the
     * history. The only other action is the export, in the menu; reverse jobs
     * are not exported. The icons move into the menu on narrower screens like
     * in {@see self::render_job_actions()}.
     *
     * @param stdClass $row Row with id, name and reverseofjobid of the job.
     * @param bool $archive Whether the row is in the tab "Archive".
     * @return string HTML of the icons.
     */
    private static function render_view_actions(stdClass $row, bool $archive): string {
        $id = (int) $row->id;

        $responsive = self::content_actions($row);
        if (!$archive) {
            $responsive[] = [
                'url' => new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $id]),
                'icon' => 'i/outcomes',
                'label' => get_string('precheck', 'tool_capscheduler'),
                'breakpoint' => 'xxl',
            ];
        }
        $responsive[] = [
            'url' => new moodle_url('/admin/tool/capscheduler/history.php', ['jobid' => $id]),
            'icon' => 'history',
            'component' => 'tool_capscheduler',
            'label' => get_string('history', 'tool_capscheduler'),
            'breakpoint' => 'xxl',
        ];

        $icons = [self::action_link(
            new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $id]),
            't/preview',
            get_string('job_view', 'tool_capscheduler')
        )];
        foreach ($responsive as $entry) {
            $icons[] = self::responsive_icon($entry);
        }

        $menu = [];
        if ($row->reverseofjobid === null) {
            $menu[] = [
                'url' => new moodle_url('/admin/tool/capscheduler/export.php', ['id' => $id, 'sesskey' => sesskey()]),
                'icon' => 't/download',
                'label' => get_string('job_export', 'tool_capscheduler'),
            ];
        }
        $icons[] = self::action_menu(array_merge($responsive, $menu));

        return implode('', $icons);
    }

    /**
     * Get the actions for the content of a job: targets and rules, or the entries of a reverse job.
     *
     * On wide screens they are icons, below 992 px menu entries, see {@see self::responsive_icon()}.
     *
     * @param stdClass $row Row with id and reverseofjobid.
     * @return array Actions as for {@see self::action_menu()}, with the key breakpoint.
     */
    private static function content_actions(stdClass $row): array {
        $id = (int) $row->id;
        if ($row->reverseofjobid !== null) {
            return [[
                'url' => new moodle_url('/admin/tool/capscheduler/reverse.php', ['jobid' => $id]),
                'icon' => 'e/undo',
                'label' => get_string('reverse_entries', 'tool_capscheduler'),
                'breakpoint' => 'lg',
            ]];
        }
        return [
            [
                'url' => new moodle_url('/admin/tool/capscheduler/targets.php', ['jobid' => $id]),
                'icon' => 'e/absolute',
                'label' => get_string('targets', 'tool_capscheduler'),
                'breakpoint' => 'lg',
            ],
            [
                'url' => new moodle_url('/admin/tool/capscheduler/rules.php', ['jobid' => $id]),
                'icon' => 'i/permissions',
                'label' => get_string('rules', 'tool_capscheduler'),
                'breakpoint' => 'lg',
            ],
        ];
    }

    /**
     * Render an action as icon that is only shown from a screen width on.
     *
     * Below the width, the same action is an entry of the menu instead, see
     * {@see self::action_menu()}. The breakpoints are those of Bootstrap:
     * 'lg' from 992 px, 'xxl' from 1400 px.
     *
     * @param array $entry Action as for {@see self::action_menu()}, with the key breakpoint.
     * @return string HTML of the icon.
     */
    private static function responsive_icon(array $entry): string {
        global $OUTPUT;

        if (isset($entry['disabled'])) {
            $icon = self::action_disabled($entry['icon'], $entry['label'], $entry['disabled']);
        } else {
            $attributes = $entry['attributes'] ?? [];
            if (!empty($entry['confirm'])) {
                $attributes += self::confirm_attributes($entry['url'], ...$entry['confirm']);
            }
            $icon = $OUTPUT->action_icon(
                $entry['url'],
                new pix_icon($entry['icon'], $entry['label'], $entry['component'] ?? 'moodle'),
                null,
                $attributes
            );
        }
        return html_writer::span($icon, 'd-none d-' . $entry['breakpoint'] . '-inline');
    }

    /**
     * Render an action icon as link, in the style of Moodle core.
     *
     * @param moodle_url $url Target of the link.
     * @param string $icon Icon, e.g. 't/edit'.
     * @param string $label Name of the action, shown as tooltip and read by screen readers.
     * @param string $component Component of the icon: Moodle core, or tool_capscheduler for the icons of the plugin.
     * @return string HTML of the link.
     */
    private static function action_link(moodle_url $url, string $icon, string $label, string $component = 'moodle'): string {
        global $OUTPUT;
        return $OUTPUT->action_icon($url, new pix_icon($icon, $label, $component));
    }

    /**
     * Data attributes for the confirmation modal of Moodle core.
     *
     * @param moodle_url $url Action URL without confirm=1.
     * @param string $labelkey String key of the action, title and button of the modal.
     * @param string $confirmkey String key of the question in the modal.
     * @param string $name Name of the job, for the question.
     * @return array Attributes for the link.
     */
    private static function confirm_attributes(moodle_url $url, string $labelkey, string $confirmkey, string $name): array {
        return [
            'data-modal' => 'confirmation',
            'data-modal-title-str' => json_encode([$labelkey, 'tool_capscheduler']),
            'data-modal-content-str' => json_encode([$confirmkey, 'tool_capscheduler', $name]),
            'data-modal-yes-button-str' => json_encode([$labelkey, 'tool_capscheduler']),
            'data-modal-destination' => (new moodle_url($url, ['confirm' => 1]))->out(false),
        ];
    }

    /**
     * Data attributes for activating a job, for the icon and the menu entry.
     *
     * With JavaScript, the module tool_capscheduler/activate_job opens a
     * dialogue with the result of the precheck; the data attributes give it
     * the job and the URLs to activate. Without JavaScript, the link opens the
     * confirmation page of index.php, which runs the precheck as well.
     *
     * @param int $id ID of the job.
     * @param string $name Name of the job, already formatted.
     * @param moodle_url $url Action URL to activate, without confirm=1.
     * @return array Attributes for the link.
     */
    private static function activate_attributes(int $id, string $name, moodle_url $url): array {
        return [
            'data-action' => 'tool_capscheduler-activate',
            'data-jobid' => $id,
            'data-jobname' => $name,
            'data-activate-url' => (new moodle_url($url, ['confirm' => 1]))->out(false),
            'data-force-url' => (new moodle_url($url, ['confirm' => 1, 'force' => 1]))->out(false),
            'data-precheck-url' => (new moodle_url('/admin/tool/capscheduler/precheck.php', ['jobid' => $id]))->out(false),
        ];
    }

    /**
     * Render an action icon that cannot be used, greyed out with the reason as tooltip.
     *
     * @param string $icon Icon of Moodle core.
     * @param string $label Name of the action.
     * @param string $reason Why the action cannot be used.
     * @return string HTML of the icon.
     */
    private static function action_disabled(string $icon, string $label, string $reason): string {
        global $OUTPUT;
        return html_writer::span(
            $OUTPUT->pix_icon($icon, '') . html_writer::span($label . ': ' . $reason, 'visually-hidden'),
            'action-icon mx-1 p-1 btn btn-link icon-no-margin tool-capscheduler-action-disabled',
            [
                'tabindex' => 0,
                'data-bs-toggle' => 'tooltip',
                'title' => $reason,
            ]
        );
    }

    /**
     * Render the menu with the less frequent actions of a job (three dots).
     *
     * Every entry is an array with the keys:
     * - icon: icon, of Moodle core unless component is given
     * - component: optional component of the icon, e.g. tool_capscheduler
     * - label: name of the action
     * - url: target of the action
     * - disabled: optional reason why the action is not possible now; the entry is shown disabled with it
     * - confirm: optional [label key, question key, job name] for the confirmation modal
     * - attributes: optional further attributes of the link, e.g. for activating
     * - breakpoint: optional; the action is an icon from this screen width on and only below it an entry
     *   of the menu, see {@see self::responsive_icon()}
     *
     * The menu needs JavaScript. Without it, the entries are shown as icons in
     * a noscript block, entries with breakpoint only below the width; their
     * links open the confirmation page of index.php instead of the modal.
     *
     * @param array[] $entries Entries of the menu.
     * @return string HTML of the menu and the fallback.
     */
    private static function action_menu(array $entries): string {
        global $OUTPUT;

        $menu = new action_menu();
        $menu->set_kebab_trigger(get_string('moreactions'));
        $menu->set_boundary('window');
        $fallback = '';
        foreach ($entries as $entry) {
            // Entries of actions that are icons on wide screens are only shown below the width: in the menu by
            // the data attribute and styles.css, in the fallback by the classes of Bootstrap.
            $class = isset($entry['breakpoint']) ? 'd-' . $entry['breakpoint'] . '-none' : '';
            $responsive = isset($entry['breakpoint']) ? ['data-tool-capscheduler-breakpoint' => $entry['breakpoint']] : [];
            $icon = new pix_icon($entry['icon'], '', $entry['component'] ?? 'moodle');

            if (isset($entry['disabled'])) {
                $a = (object) ['action' => $entry['label'], 'reason' => $entry['disabled']];
                $label = get_string('job_action_disabled', 'tool_capscheduler', $a);
                $menu->add(new link_secondary(
                    new moodle_url('/admin/tool/capscheduler/index.php'),
                    $icon,
                    $label,
                    ['aria-disabled' => 'true', 'tabindex' => -1] + $responsive
                ));
                if ($class !== '') {
                    $disabled = self::action_disabled($entry['icon'], $entry['label'], $entry['disabled']);
                    $fallback .= html_writer::span($disabled, $class);
                }
                continue;
            }

            $attributes = ($entry['attributes'] ?? []) + $responsive;
            if (!empty($entry['confirm'])) {
                $attributes += self::confirm_attributes($entry['url'], ...$entry['confirm']);
            }
            $menu->add(new link_secondary($entry['url'], $icon, $entry['label'], $attributes));
            $link = self::action_link($entry['url'], $entry['icon'], $entry['label'], $entry['component'] ?? 'moodle');
            $fallback .= $class !== '' ? html_writer::span($link, $class) : $link;
        }

        return $OUTPUT->render($menu) . html_writer::tag('noscript', $fallback);
    }
}
