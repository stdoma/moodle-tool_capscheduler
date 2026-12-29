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

namespace tool_capscheduler\reportbuilder\local\entities;

use core_collator;
use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use html_writer;
use lang_string;
use moodle_url;
use stdClass;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\job as job_persistent;
use tool_capscheduler\local\page_helper;
use tool_capscheduler\local\pattern;
use tool_capscheduler\local\rule;
use tool_capscheduler\local\target;

/**
 * Report builder entity for the jobs of the capability scheduler.
 *
 * Provides the columns and filters of the job list. The folder of a job is
 * joined into this entity, because a job has at most one folder and the
 * folder is only shown as part of the job.
 *
 * Columns: name (with info icon for the description, the schedule and the
 * last run), folder (with info icon), target level, number of targets and
 * rules (with the names as tooltip), schedule (next run, summary and last
 * run) and status. Target level and status are abbreviated on narrow
 * screens. Filters: name, folder, target level, schedule type and status.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job extends base {
    /**
     * Database tables used by this entity.
     *
     * @return string[] Table names.
     */
    protected function get_default_tables(): array {
        return [
            'tool_capscheduler_job',
            'tool_capscheduler_folder',
        ];
    }

    /**
     * Title of the entity, shown in the report builder.
     *
     * @return lang_string Title.
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('report_entity_job', 'tool_capscheduler');
    }

    /**
     * Initialise the entity: add its columns and filters, and the filters as conditions.
     *
     * Moodle 5.2 and later do this in the base class. Moodle 5.1 declares the
     * method abstract, so every entity must implement it; this implementation
     * works in all supported versions.
     *
     * @return self
     */
    public function initialise(): self {
        foreach ($this->get_available_columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->get_available_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Define the columns of the entity.
     *
     * @return column[] Columns.
     */
    protected function get_available_columns(): array {
        $jobalias = $this->get_table_alias('tool_capscheduler_job');
        $folderalias = $this->get_table_alias('tool_capscheduler_folder');
        $folderjoin = "LEFT JOIN {tool_capscheduler_folder} {$folderalias} ON {$folderalias}.id = {$jobalias}.folderid";

        // Name, linked to the edit page, with info icon for the description.
        $columns[] = (new column(
            'name',
            new lang_string('job_name', 'tool_capscheduler'),
            $this->get_entity_name()
        ))
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$jobalias}.name")
            ->add_field("{$jobalias}.description")
            ->add_field("{$jobalias}.descriptionformat")
            ->add_field("{$jobalias}.id", 'jobid')
            ->set_is_sortable(true, ['name'])
            ->add_callback(static function (?string $name, stdClass $row): string {
                $name = format_string((string) $name);
                $link = html_writer::link(
                    new moodle_url('/admin/tool/capscheduler/edit.php', ['id' => $row->jobid]),
                    $name
                );
                // The info icon shows the description, the schedule and the last run. On narrow screens the
                // schedule column only shows the next run, so the icon is the way to the rest. Below the name:
                // the links between a reverse job and its original.
                $job = new job_persistent((int) $row->jobid);
                return $link . page_helper::description_icon(
                    $name,
                    $row->description,
                    (int) $row->descriptionformat,
                    page_helper::schedule_details($job)
                ) . page_helper::reverse_note($job);
            });

        // Folder with info icon. Sorting follows the order of the folders, then the job name,
        // so the jobs of a folder stay together.
        $columns[] = (new column(
            'folder',
            new lang_string('job_folder', 'tool_capscheduler'),
            $this->get_entity_name()
        ))
            ->add_join($folderjoin)
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$folderalias}.name", 'foldername')
            ->add_field("{$folderalias}.description", 'folderdescription')
            ->add_field("{$folderalias}.descriptionformat", 'folderdescriptionformat')
            ->add_field("{$folderalias}.sortorder", 'foldersortorder')
            ->add_field("{$jobalias}.name", 'jobname')
            ->add_field("{$jobalias}.folderid", 'folderid')
            ->set_is_sortable(true, ['foldersortorder', 'foldername', 'jobname'])
            ->add_callback(static function (?string $foldername, stdClass $row): string {
                if ($foldername === null) {
                    return '';
                }
                $foldername = format_string($foldername);
                return $foldername . page_helper::description_icon(
                    $foldername,
                    $row->folderdescription,
                    (int) $row->folderdescriptionformat
                );
            });

        // Target level. Heading and value are abbreviated on narrow screens.
        $columns[] = (new column(
            'targetlevel',
            self::responsive_title('job_targetlevel'),
            $this->get_entity_name()
        ))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$jobalias}.targetlevel")
            ->set_is_sortable(true)
            ->add_callback(static function (?int $level): string {
                $keys = [CONTEXT_COURSECAT => 'job_targetlevel_coursecat', CONTEXT_COURSE => 'job_targetlevel_course'];
                return isset($keys[$level]) ? self::responsive_text($keys[$level]) : '';
            });

        // Number of targets and patterns, with their names as tooltip.
        $targetalias = database::generate_alias();
        $patternalias = database::generate_alias();
        $columns[] = (new column(
            'targets',
            new lang_string('targets', 'tool_capscheduler'),
            $this->get_entity_name()
        ))
            ->set_type(column::TYPE_INTEGER)
            ->add_field(
                "(SELECT COUNT(1) FROM {tool_capscheduler_target} {$targetalias} WHERE {$targetalias}.jobid = {$jobalias}.id)" .
                " + (SELECT COUNT(1) FROM {tool_capscheduler_pattern} {$patternalias}" .
                " WHERE {$patternalias}.jobid = {$jobalias}.id)",
                'targetcount'
            )
            ->add_field("{$jobalias}.id", 'jobid')
            ->set_is_sortable(true, ['targetcount'])
            ->add_header_attributes(['class' => 'text-center'])
            ->add_attributes(['class' => 'text-center'])
            ->add_callback(static function (?int $count, stdClass $row): string {
                return page_helper::count_with_list(
                    (int) $count,
                    self::get_target_names((int) $row->jobid),
                    new moodle_url('/admin/tool/capscheduler/targets.php', ['jobid' => $row->jobid])
                );
            });

        // Number of rules, with role, capability and permission as tooltip.
        $rulealias = database::generate_alias();
        $columns[] = (new column(
            'rules',
            new lang_string('rules', 'tool_capscheduler'),
            $this->get_entity_name()
        ))
            ->set_type(column::TYPE_INTEGER)
            ->add_field(
                "(SELECT COUNT(1) FROM {tool_capscheduler_rule} {$rulealias} WHERE {$rulealias}.jobid = {$jobalias}.id)",
                'rulecount'
            )
            ->add_field("{$jobalias}.id", 'jobid')
            ->set_is_sortable(true, ['rulecount'])
            ->add_header_attributes(['class' => 'text-center'])
            ->add_attributes(['class' => 'text-center'])
            ->add_callback(static function (?int $count, stdClass $row): string {
                return page_helper::count_with_list(
                    (int) $count,
                    self::get_rule_names((int) $row->jobid),
                    new moodle_url('/admin/tool/capscheduler/rules.php', ['jobid' => $row->jobid])
                );
            });

        // Schedule: next run and a short summary below, then the last run as link to the history.
        // On narrow screens only the next run; the rest is in the info icon of the name. Sorted by the stored next run.
        $columns[] = (new column(
            'schedule',
            new lang_string('job_schedule', 'tool_capscheduler'),
            $this->get_entity_name()
        ))
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$jobalias}.nextrun")
            ->add_field("{$jobalias}.id", 'jobid')
            ->set_is_sortable(true)
            ->add_callback(static function (?int $nextrun, stdClass $row): string {
                $job = new job_persistent((int) $row->jobid);
                return page_helper::schedule_cell($job) . page_helper::last_run($job);
            });

        // Status: active or inactive, as badge in the colours of the theme. Heading and badge are abbreviated
        // on narrow screens.
        $columns[] = (new column(
            'enabled',
            self::responsive_title('job_status'),
            $this->get_entity_name()
        ))
            ->set_type(column::TYPE_BOOLEAN)
            ->add_field("{$jobalias}.enabled")
            ->set_is_sortable(true)
            ->add_header_attributes(['class' => 'text-center'])
            ->add_attributes(['class' => 'text-center'])
            ->add_callback(static function (?bool $enabled): string {
                $key = $enabled ? 'job_status_active' : 'job_status_inactive';
                return html_writer::span(self::responsive_text($key), 'badge ' . ($enabled ? 'bg-success' : 'bg-secondary'));
            });

        return $columns;
    }

    /**
     * Define the filters of the entity.
     *
     * @return filter[] Filters.
     */
    protected function get_available_filters(): array {
        $jobalias = $this->get_table_alias('tool_capscheduler_job');

        // Name.
        $filters[] = new filter(
            text::class,
            'name',
            new lang_string('job_name', 'tool_capscheduler'),
            $this->get_entity_name(),
            "{$jobalias}.name"
        );

        // Folder, including "No folder". The filter of the report builder treats 0 as "any value",
        // so jobs without folder (folderid 0) are mapped to -1.
        $filters[] = (new filter(
            select::class,
            'folder',
            new lang_string('job_folder', 'tool_capscheduler'),
            $this->get_entity_name(),
            "COALESCE(NULLIF({$jobalias}.folderid, 0), -1)"
        ))
            ->set_options_callback(static function (): array {
                return [-1 => get_string('job_folder_none', 'tool_capscheduler')] + folder::get_options();
            });

        // Target level.
        $filters[] = (new filter(
            select::class,
            'targetlevel',
            new lang_string('job_targetlevel', 'tool_capscheduler'),
            $this->get_entity_name(),
            "{$jobalias}.targetlevel"
        ))
            ->set_options(self::get_targetlevel_options());

        // Schedule type, e.g. to find the jobs without schedule. As for the folder,
        // "No schedule" (0) is mapped to -1, because the filter treats 0 as "any value".
        $filters[] = (new filter(
            select::class,
            'scheduletype',
            new lang_string('job_scheduletype', 'tool_capscheduler'),
            $this->get_entity_name(),
            "COALESCE(NULLIF({$jobalias}.scheduletype, 0), -1)"
        ))
            ->set_options_callback(static function (): array {
                return [
                    -1 => get_string('job_schedule_none', 'tool_capscheduler'),
                    job_persistent::SCHEDULE_INTERVAL => get_string('job_scheduletype_interval', 'tool_capscheduler'),
                    job_persistent::SCHEDULE_LIST => get_string('job_scheduletype_list', 'tool_capscheduler'),
                ];
            });

        // Status.
        $filters[] = new filter(
            boolean_select::class,
            'enabled',
            new lang_string('job_status_active', 'tool_capscheduler'),
            $this->get_entity_name(),
            "{$jobalias}.enabled"
        );

        return $filters;
    }

    /**
     * Text that is abbreviated on narrow screens (below 992 px), e.g. in a narrow column.
     *
     * Both versions are in the HTML; the classes of Bootstrap show the one
     * that fits the screen width. The abbreviation has the full text as
     * tooltip, and screen readers read the full text. Public, because the
     * column headings of {@see self::responsive_title()} use it as well.
     *
     * @param string $identifier String key of the full text; the abbreviation has the key with the suffix "_short".
     * @return string HTML of the text.
     */
    public static function responsive_text(string $identifier): string {
        $full = get_string($identifier, 'tool_capscheduler');
        $short = html_writer::span(get_string($identifier . '_short', 'tool_capscheduler'), '', ['aria-hidden' => 'true'])
            . html_writer::span($full, 'visually-hidden');
        return html_writer::span($full, 'd-none d-lg-inline')
            . html_writer::span($short, 'd-lg-none', ['title' => $full, 'data-bs-toggle' => 'tooltip']);
    }

    /**
     * Column heading that is abbreviated on narrow screens, see {@see self::responsive_text()}.
     *
     * The report builder expects the heading as lang_string. This one gives
     * the HTML with both versions instead of the plain text; its identifier
     * stays the key of the full text.
     *
     * @param string $identifier String key of the full heading; the abbreviation has the key with the suffix "_short".
     * @return lang_string The heading.
     */
    private static function responsive_title(string $identifier): lang_string {
        return new class ($identifier) extends lang_string {
            /**
             * Create the heading.
             *
             * @param string $identifier String key of the full heading.
             */
            public function __construct(string $identifier) {
                parent::__construct($identifier, 'tool_capscheduler');
            }

            /**
             * Get the heading as HTML with the full and the abbreviated version.
             *
             * @param string|null $lang Not used; the heading is always in the current language.
             * @return string HTML of the heading.
             */
            public function out($lang = null): string {
                return job::responsive_text($this->get_identifier());
            }

            /**
             * Get the heading as HTML, see out().
             *
             * @return string HTML of the heading.
             */
            public function __toString(): string {
                return $this->out();
            }
        };
    }

    /**
     * Names of the target levels.
     *
     * @return string[] Names, keyed by context level.
     */
    private static function get_targetlevel_options(): array {
        return [
            CONTEXT_COURSECAT => get_string('job_targetlevel_coursecat', 'tool_capscheduler'),
            CONTEXT_COURSE => get_string('job_targetlevel_course', 'tool_capscheduler'),
        ];
    }

    /**
     * Names of the targets of a job, sorted, and after them its patterns, for the tooltip.
     *
     * @param int $jobid ID of the job.
     * @return string[] Names of the targets and labels of the patterns.
     */
    private static function get_target_names(int $jobid): array {
        $names = [];
        foreach (target::get_records(['jobid' => $jobid]) as $target) {
            $names[] = $target->get_display_name();
        }
        core_collator::asort($names);
        foreach (pattern::get_records(['jobid' => $jobid], 'id') as $pattern) {
            $names[] = get_string('pattern_short', 'tool_capscheduler', $pattern->get_label());
        }
        return array_values($names);
    }

    /**
     * Rules of a job as text ("Role: capability (permission)"), sorted, for the tooltip.
     *
     * @param int $jobid ID of the job.
     * @return string[] Descriptions of the rules.
     */
    private static function get_rule_names(int $jobid): array {
        static $roles = null;
        if ($roles === null) {
            $roles = role_get_names(\context_system::instance(), ROLENAME_ALIAS, true);
        }
        $permissions = rule::get_permission_names();

        $names = [];
        foreach (rule::get_records(['jobid' => $jobid]) as $rule) {
            $names[] = get_string('rule_summary', 'tool_capscheduler', (object) [
                'role' => $roles[$rule->get('roleid')] ?? $rule->get('roleid'),
                'capability' => get_capability_string($rule->get('capability')),
                'permission' => $permissions[$rule->get('permission')] ?? $rule->get('permission'),
            ]);
        }
        core_collator::asort($names);
        return array_values($names);
    }
}
