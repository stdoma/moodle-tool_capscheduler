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

namespace tool_capscheduler\local;

use context;
use stdClass;

/**
 * Precheck of a job: what would change, and can the job run at all?
 *
 * The precheck looks at every combination of target and rule of a job and
 * reports for each one the current value, the target value, how many course
 * categories and courses are affected and whether there are problems:
 *
 * - Errors: the change cannot be made, e.g. because the course category, the
 *   role or the capability no longer exists. A job with errors is not run.
 * - Warnings: the change can be made, but may not have the intended effect,
 *   e.g. because "Prohibit" is set further up, or the capability is risky.
 * - Unchanged: the current value already matches the target value.
 *
 * The targets of a job include the course categories or courses its patterns
 * find at the moment of the check ({@see pattern}); {@see self::get_patterns()}
 * lists what every pattern found. A course category that lies below another
 * target of the job gets a note: the permission is set above and inherited
 * anyway.
 *
 * For a reverse job, every entry is checked instead ({@see reverse}), with
 * the permission to restore as target value. If the context no longer has
 * the permission the original set, there is a warning: the entry is skipped
 * when the job runs.
 *
 * The precheck only reads, it never changes anything. It is used on the
 * precheck page, when a job is activated, on the confirmation pages for
 * running and activating, before every run and with the pre-warning.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class precheck {
    /** @var int The change can be made as planned. */
    const STATUS_OK = 0;

    /** @var int The current value already matches the target value, nothing changes. */
    const STATUS_UNCHANGED = 1;

    /** @var int The change can be made, but may not have the intended effect. */
    const STATUS_WARNING = 2;

    /** @var int The change cannot be made. */
    const STATUS_ERROR = 3;

    /** @var job The checked job. */
    private job $job;

    /** @var stdClass[] Result for every combination of target and rule, see {@see self::get_items()}. */
    private array $items = [];

    /** @var string[] Errors of the job as a whole, e.g. that it has no targets. */
    private array $joberrors = [];

    /** @var stdClass[] Patterns of the job with what they found, see {@see self::get_patterns()}. */
    private array $patterns = [];

    /**
     * Run the precheck for a job.
     *
     * @param job $job The job to check.
     */
    public function __construct(job $job) {
        $this->job = $job;
        $this->check();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Result of the precheck.

    /**
     * Get the checked job.
     *
     * @return job The job.
     */
    public function get_job(): job {
        return $this->job;
    }

    /**
     * Get the result for every combination of target and rule.
     *
     * Each item has the properties:
     * - targetid, contextid, contextname: the target,
     * - roleid, rolename, capability: the rule,
     * - current: current override in the target (CAP_* value), null if not set,
     * - target: value the job sets (CAP_* value, CAP_INHERIT removes the override),
     * - categories, courses: number of affected course categories and courses,
     * - unchanged: whether the current value already matches the target value,
     * - status: one of the STATUS_* constants, the most severe problem found,
     * - messages: texts describing the problems found,
     * - shortmessages: the same texts abbreviated for narrow screens, in the same order.
     *
     * @return stdClass[] Items, ordered by target and rule.
     */
    public function get_items(): array {
        return $this->items;
    }

    /**
     * Get the errors of the job as a whole, e.g. that it has no targets or no rules.
     *
     * @return string[] Error messages.
     */
    public function get_job_errors(): array {
        return $this->joberrors;
    }

    /**
     * Get the patterns of the job with the course categories or courses they found.
     *
     * Every pattern has:
     * - label: the pattern with its field, see {@see pattern::get_label()}
     * - names: names of the course categories or courses found, sorted; empty if nothing was found
     *
     * @return stdClass[] Patterns, in the order they were added.
     */
    public function get_patterns(): array {
        return $this->patterns;
    }

    /**
     * Get the overall result: the most severe status of all items.
     *
     * @return int One of the STATUS_* constants.
     */
    public function get_status(): int {
        if ($this->joberrors) {
            return self::STATUS_ERROR;
        }
        $status = self::STATUS_OK;
        foreach ($this->items as $item) {
            $status = max($status, $item->status);
        }
        return $status;
    }

    /**
     * Count the items per status.
     *
     * Used for short summaries, e.g. when a job is activated from the job list.
     * Errors of the job as a whole are not counted here, see {@see self::get_job_errors()}.
     *
     * @return int[] Number of items, keyed by the STATUS_* constants.
     */
    public function get_counts(): array {
        $counts = array_fill_keys(
            [self::STATUS_OK, self::STATUS_UNCHANGED, self::STATUS_WARNING, self::STATUS_ERROR],
            0
        );
        foreach ($this->items as $item) {
            $counts[$item->status]++;
        }
        return $counts;
    }

    /**
     * Whether the precheck found errors. A job with errors must not run.
     *
     * @return bool True if there is at least one error.
     */
    public function has_errors(): bool {
        return $this->get_status() === self::STATUS_ERROR;
    }

    /**
     * Whether the precheck found warnings.
     *
     * @return bool True if at least one item has a warning.
     */
    public function has_warnings(): bool {
        foreach ($this->items as $item) {
            if ($item->status === self::STATUS_WARNING) {
                return true;
            }
        }
        return false;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Checks.

    /**
     * Check all combinations of targets and rules of the job, or all entries of a reverse job.
     */
    private function check(): void {
        if ($this->job->is_reverse()) {
            $this->check_reverse();
            return;
        }
        $jobid = $this->job->get('id');
        $targets = target::get_for_job($jobid);
        $rules = rule::get_records(['jobid' => $jobid], 'id');
        $patterns = pattern::get_records(['jobid' => $jobid], 'id');
        foreach ($patterns as $pattern) {
            $this->patterns[] = (object) ['label' => $pattern->get_label(), 'names' => $pattern->get_target_names()];
        }

        if (!$targets && !$patterns) {
            $this->joberrors[] = get_string('precheck_notargets', 'tool_capscheduler');
        } else if (!$targets) {
            // The job only has patterns, and they find nothing at the moment.
            $this->joberrors[] = get_string('precheck_patternsnomatch', 'tool_capscheduler');
        } else if (!array_filter($targets, fn(target $target): bool => (bool) $target->get_context())) {
            // All targets were deleted in Moodle: the job has nothing left to change.
            $this->joberrors[] = get_string('precheck_alltargetsmissing', 'tool_capscheduler');
        }
        if (!$rules) {
            $this->joberrors[] = get_string('precheck_norules', 'tool_capscheduler');
        }

        $roles = role_get_names(null, ROLENAME_ALIAS, true);
        $allowed = rule::get_capability_options((int) $this->job->get('targetlevel'));
        $inherited = self::find_inherited($targets);
        foreach ($targets as $contextid => $target) {
            foreach ($rules as $rule) {
                $item = $this->check_item($target, $rule, $roles, $allowed);
                if (isset($inherited[$contextid]) && $item->status !== self::STATUS_ERROR) {
                    self::add_message($item, self::STATUS_OK, ...self::message('precheck_inherited', $inherited[$contextid]));
                }
                $this->items[] = $item;
            }
        }
    }

    /**
     * Find the targets that lie below another target of the job.
     *
     * This can happen with course categories, e.g. if a pattern finds both
     * "SMSB-WiSe26" and its subcategory "SMSB-WiSe26-WPM". Setting the
     * permission on both does no harm, but the one below is inherited anyway.
     *
     * @param target[] $targets Targets of the job, keyed by context ID.
     * @return string[] Name of the target above, keyed by context ID of the target below.
     */
    private static function find_inherited(array $targets): array {
        $inherited = [];
        foreach ($targets as $contextid => $target) {
            $context = $target->get_context();
            if (!$context) {
                continue;
            }
            // The nearest target above is named; the parent contexts start with the nearest one.
            $above = array_intersect($context->get_parent_context_ids(), array_keys($targets));
            if ($above) {
                $inherited[$contextid] = $targets[reset($above)]->get_display_name();
            }
        }
        return $inherited;
    }

    /**
     * Check all entries of a reverse job.
     *
     * Every entry is checked like a combination of target and rule. In
     * addition, an entry whose context no longer has the permission the
     * original set gets a warning, because it is skipped when the job runs.
     */
    private function check_reverse(): void {
        $entries = reverse::get_records(['jobid' => $this->job->get('id')], 'id');
        if (!$entries) {
            $this->joberrors[] = get_string('precheck_noentries', 'tool_capscheduler');
            return;
        }

        $roles = role_get_names(null, ROLENAME_ALIAS, true);
        $allowed = rule::get_capability_options((int) $this->job->get('targetlevel'));
        $permissions = rule::get_permission_names();
        foreach ($entries as $entry) {
            $item = $this->check_item($entry->as_target(), $entry->as_rule(), $roles, $allowed);
            $expected = (int) $entry->get('expected');
            $current = $item->current ?? CAP_INHERIT;
            // Only for entries that can be checked at all: the context exists and there is no error.
            if ($entry->get_context() && $item->status !== self::STATUS_ERROR && !$item->unchanged && $current !== $expected) {
                $a = (object) [
                    'current' => $permissions[$current] ?? $current,
                    'expected' => $permissions[$expected] ?? $expected,
                ];
                self::add_message($item, self::STATUS_WARNING, ...self::message('precheck_reverseconflict', $a));
            }
            $this->items[] = $item;
        }
    }

    /**
     * Check one combination of target and rule.
     *
     * First the errors are checked. If there is an error, the other checks are
     * skipped, because they need the context, the role and the capability.
     *
     * @param target $target The target.
     * @param rule $rule The rule.
     * @param string[] $roles Names of all roles, keyed by role ID.
     * @param string[] $allowed Capabilities that can be set at the target level of the job, keyed by name.
     * @return stdClass The result, see {@see self::get_items()}.
     */
    private function check_item(target $target, rule $rule, array $roles, array $allowed): stdClass {
        global $DB;

        $roleid = (int) $rule->get('roleid');
        $capability = $rule->get('capability');
        $item = (object) [
            'targetid' => (int) $target->get('id'),
            'contextid' => (int) $target->get('contextid'),
            'contextname' => $target->get_display_name(),
            'roleid' => $roleid,
            'rolename' => $roles[$roleid] ?? get_string('precheck_rolename_missing', 'tool_capscheduler', $roleid),
            'capability' => $capability,
            'current' => null,
            'target' => (int) $rule->get('permission'),
            'categories' => 0,
            'courses' => 0,
            'unchanged' => false,
            'status' => self::STATUS_OK,
            'messages' => [],
            'shortmessages' => [],
        ];

        // A target whose course category or course was deleted in Moodle is skipped when the job runs:
        // there is nothing left to change. The other checks need the context, so they are left out.
        $context = $target->get_context();
        if (!$context) {
            self::add_message($item, self::STATUS_WARNING, ...self::message('precheck_contextmissing'));
            return $item;
        }

        // Errors: the change cannot be made at all.
        if ((int) $context->contextlevel !== (int) $this->job->get('targetlevel')) {
            self::add_message($item, self::STATUS_ERROR, ...self::message('precheck_contextlevel'));
        }
        if (!isset($roles[$roleid])) {
            self::add_message($item, self::STATUS_ERROR, ...self::message('precheck_rolemissing'));
        }
        $capinfo = get_capability_info($capability, false);
        if (!$capinfo) {
            self::add_message($item, self::STATUS_ERROR, ...self::message('precheck_capabilitymissing'));
        } else if (!array_key_exists($capability, $allowed)) {
            self::add_message($item, self::STATUS_ERROR, ...self::message('precheck_capabilitylevel'));
        }
        if ($item->status === self::STATUS_ERROR) {
            return $item;
        }

        // Current value and scope.
        $current = $DB->get_field('role_capabilities', 'permission', [
            'contextid' => $context->id,
            'roleid' => $roleid,
            'capability' => $capability,
        ]);
        $item->current = ($current === false) ? null : (int) $current;
        $item->unchanged = (($item->current ?? CAP_INHERIT) === $item->target);
        [$item->categories, $item->courses] = self::count_affected($context);

        // Warnings: the change can be made, but may not have the intended effect.
        // "Prohibit" always wins, so these two checks are not needed when the job prohibits.
        if ($item->target !== CAP_PROHIBIT) {
            if (self::has_prohibit_above($context, $roleid, $capability)) {
                self::add_message($item, self::STATUS_WARNING, ...self::message('precheck_prohibitabove'));
            }
            $below = self::count_overrides_below($context, $roleid, $capability, $item->target);
            if ($below) {
                self::add_message($item, self::STATUS_WARNING, ...self::message('precheck_overridesbelow', $below));
            }
        }
        $risks = [];
        foreach (get_all_risks() as $riskname => $riskbit) {
            if ($capinfo->riskbitmask & $riskbit) {
                $risks[] = get_string($riskname . 'short', 'admin');
            }
        }
        if ($risks) {
            // On narrow screens only the names of the risks.
            $message = get_string('precheck_risks', 'tool_capscheduler', implode(', ', $risks));
            self::add_message($item, self::STATUS_WARNING, $message, implode(', ', $risks));
        }

        // Unchanged: shown as note, the status only changes if there is nothing more severe.
        if ($item->unchanged) {
            self::add_message($item, self::STATUS_UNCHANGED, ...self::message('precheck_unchanged'));
        }

        return $item;
    }

    /**
     * Add a message to an item and raise its status if the new one is more severe.
     *
     * Every message has a short version for narrow screens, where the full
     * texts would make the rows of the precheck table very high; see
     * {@see page_helper::responsive_message()}.
     *
     * @param stdClass $item The item.
     * @param int $status Status of the message, one of the STATUS_* constants.
     * @param string $message The message.
     * @param string|null $short Short version of the message, null to use the full message.
     */
    private static function add_message(stdClass $item, int $status, string $message, ?string $short = null): void {
        $item->messages[] = $message;
        $item->shortmessages[] = $short ?? $message;
        $item->status = max($item->status, $status);
    }

    /**
     * Get a message with its short version, both from the strings of the plugin.
     *
     * Meant to be passed on with the spread operator:
     * self::add_message($item, $status, ...self::message('precheck_unchanged')).
     *
     * @param string $identifier String key of the message; the short version has the key with the suffix "_short".
     * @param mixed $a Value for the placeholders of both strings.
     * @return string[] The message and its short version.
     */
    private static function message(string $identifier, $a = null): array {
        return [
            get_string($identifier, 'tool_capscheduler', $a),
            get_string($identifier . '_short', 'tool_capscheduler', $a),
        ];
    }

    /**
     * Count the course categories and courses affected by a change in a context.
     *
     * For a course category these are all course categories and courses below
     * it, for a course it is the course itself.
     *
     * @param context $context Context of the target.
     * @return int[] Number of course categories and number of courses.
     */
    private static function count_affected(context $context): array {
        global $DB;

        if ((int) $context->contextlevel === CONTEXT_COURSE) {
            return [0, 1];
        }
        $select = $DB->sql_like('path', ':path') . ' AND contextlevel = :level';
        $path = $context->path . '/%';
        return [
            $DB->count_records_select('context', $select, ['path' => $path, 'level' => CONTEXT_COURSECAT]),
            $DB->count_records_select('context', $select, ['path' => $path, 'level' => CONTEXT_COURSE]),
        ];
    }

    /**
     * Check whether the capability is prohibited for the role further up.
     *
     * "Prohibit" cannot be overridden in a context below, so a job that
     * allows or prevents the capability there has no effect. The role
     * definition counts as well, as it is stored in the system context.
     *
     * @param context $context Context of the target.
     * @param int $roleid ID of the role.
     * @param string $capability Name of the capability.
     * @return bool True if a parent context prohibits the capability.
     */
    private static function has_prohibit_above(context $context, int $roleid, string $capability): bool {
        global $DB;

        $parentids = $context->get_parent_context_ids();
        if (!$parentids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($parentids, SQL_PARAMS_NAMED);
        $params += ['roleid' => $roleid, 'capability' => $capability, 'prohibit' => CAP_PROHIBIT];
        return $DB->record_exists_select(
            'role_capabilities',
            "contextid $insql AND roleid = :roleid AND capability = :capability AND permission = :prohibit",
            $params
        );
    }

    /**
     * Count the overrides below the target that set a different value.
     *
     * Such overrides keep their own value in their course category or
     * course, so the change of the job does not reach them.
     *
     * @param context $context Context of the target.
     * @param int $roleid ID of the role.
     * @param string $capability Name of the capability.
     * @param int $permission Value the job sets.
     * @return int Number of overrides with a different value.
     */
    private static function count_overrides_below(context $context, int $roleid, string $capability, int $permission): int {
        global $DB;

        $sql = "SELECT COUNT(1)
                FROM {role_capabilities} rc
                JOIN {context} c ON c.id = rc.contextid
                WHERE rc.roleid = :roleid
                    AND rc.capability = :capability
                    AND rc.permission <> :permission
                    AND " . $DB->sql_like('c.path', ':path');
        return $DB->count_records_sql($sql, [
            'roleid' => $roleid,
            'capability' => $capability,
            'permission' => $permission,
            'path' => $context->path . '/%',
        ]);
    }
}
