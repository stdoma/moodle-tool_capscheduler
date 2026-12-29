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

use lang_string;

/**
 * A rule of a job: set one capability for one role to one permission.
 *
 * When the job runs, every rule of the job is applied to every target. Rules
 * are edited per role in a table like the Moodle permissions page, see
 * {@see self::save_for_role()}.
 *
 * Checks on the job and the deactivation of the job on every change are
 * inherited from {@see job_item}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule extends job_item {
    /** @var string Database table of this persistent. */
    const TABLE = 'tool_capscheduler_rule';

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of a rule.
     *
     * All properties are required. The permission is restricted to the four
     * values Moodle uses for overrides (inherit, allow, prevent, prohibit).
     *
     * @return array Property definitions as expected by {@see \core\persistent}.
     */
    protected static function define_properties(): array {
        return [
            // Job this rule belongs to.
            'jobid' => [
                'type' => PARAM_INT,
            ],
            // Role whose permission is changed.
            'roleid' => [
                'type' => PARAM_INT,
            ],
            // Capability name, e.g. enrol/self:unenrolself.
            'capability' => [
                'type' => PARAM_CAPABILITY,
            ],
            // Target permission. CAP_INHERIT removes the override.
            'permission' => [
                'type' => PARAM_INT,
                'choices' => [CAP_INHERIT, CAP_ALLOW, CAP_PREVENT, CAP_PROHIBIT],
            ],
        ];
    }

    /**
     * Validate the role.
     *
     * @param int $value ID of the role.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_roleid($value) {
        global $DB;

        if (!$DB->record_exists('role', ['id' => $value])) {
            return new lang_string('error_roleinvalid', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the capability.
     *
     * Three checks, in this order:
     * 1. The capability exists (it may disappear when a plugin is uninstalled).
     * 2. It can be overridden at the target level of the job, see
     *    {@see self::get_capability_options()}.
     * 3. The job does not contain a rule for this role and capability yet.
     *    This is also protected by a unique index, but checking here gives a
     *    readable error instead of a database exception.
     *
     * If the job itself is invalid, only the first check is done, the job
     * error is reported by {@see job_item::validate_jobid()}.
     *
     * @param string $value Name of the capability.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_capability($value) {
        global $DB;

        if (!get_capability_info($value)) {
            return new lang_string('error_capabilityinvalid', 'tool_capscheduler');
        }

        $targetlevel = $this->get_job_targetlevel();
        if ($targetlevel === null) {
            return true;
        }
        if (!array_key_exists($value, self::get_capability_options($targetlevel))) {
            return new lang_string('error_capabilitynotincontext', 'tool_capscheduler');
        }

        $select = 'jobid = :jobid AND roleid = :roleid AND capability = :capability AND id <> :id';
        $params = [
            'jobid' => $this->raw_get('jobid'),
            'roleid' => $this->raw_get('roleid'),
            'capability' => $value,
            'id' => (int) $this->raw_get('id'),
        ];
        if ($DB->record_exists_select(self::TABLE, $select, $params)) {
            return new lang_string('error_duplicaterule', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Permissions and capabilities that can be used in rules.

    /**
     * Get the display names of the four permission values.
     *
     * Uses the strings of the Moodle role management, so the plugin shows the
     * same words as the permissions page (Inherit, Allow, Prevent, Prohibit).
     *
     * @return string[] Display names, keyed by the CAP_* constant.
     */
    public static function get_permission_names(): array {
        return [
            CAP_INHERIT => get_string('inherit', 'role'),
            CAP_ALLOW => get_string('allow', 'role'),
            CAP_PREVENT => get_string('prevent', 'role'),
            CAP_PROHIBIT => get_string('prohibit', 'role'),
        ];
    }

    /**
     * Get the capabilities that can be overridden at a target level.
     *
     * For courses these are the course, activity and block capabilities, for
     * course categories additionally the category capabilities. This is the
     * same set Moodle offers on the permissions page of such a context, and
     * in the same order: by context level, then component, then name.
     *
     * @param int $targetlevel CONTEXT_COURSECAT or CONTEXT_COURSE.
     * @return \stdClass[] Records with id, name, component, contextlevel and riskbitmask, keyed by ID.
     */
    public static function get_capabilities(int $targetlevel): array {
        global $DB;

        $levels = [CONTEXT_COURSE, CONTEXT_MODULE, CONTEXT_BLOCK];
        if ($targetlevel === CONTEXT_COURSECAT) {
            $levels[] = CONTEXT_COURSECAT;
        }
        [$insql, $params] = $DB->get_in_or_equal($levels);
        return $DB->get_records_select(
            'capabilities',
            "contextlevel $insql",
            $params,
            'contextlevel, component, name',
            'id, name, component, contextlevel, riskbitmask'
        );
    }

    /**
     * Get the capabilities of a target level as options for a selection.
     *
     * @param int $targetlevel CONTEXT_COURSECAT or CONTEXT_COURSE.
     * @return string[] Display names ("Readable name (capability)"), keyed by capability name, sorted by name.
     */
    public static function get_capability_options(int $targetlevel): array {
        $names = array_column(self::get_capabilities($targetlevel), 'name');
        sort($names);

        $options = [];
        foreach ($names as $name) {
            $options[$name] = get_capability_string($name) . ' (' . $name . ')';
        }
        return $options;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Several rules of a job.

    /**
     * Save the rules of one role in one go.
     *
     * Used by the rule page, which shows all capabilities of the target level
     * for one role, like the Moodle permissions page. For each capability in
     * $permissions:
     * - null ("no change") removes an existing rule,
     * - a CAP_* value creates the rule or updates an existing one.
     *
     * Capabilities not listed in $permissions are left as they are. All
     * changes are saved in one transaction: if one of them is invalid, none is
     * saved.
     *
     * @param int $jobid ID of the job.
     * @param int $roleid ID of the role.
     * @param array $permissions CAP_* value or null, keyed by capability name.
     * @return int Number of created, changed and removed rules; 0 if nothing changed.
     */
    public static function save_for_role(int $jobid, int $roleid, array $permissions): int {
        global $DB;

        $existing = [];
        foreach (self::get_records(['jobid' => $jobid, 'roleid' => $roleid]) as $rule) {
            $existing[$rule->get('capability')] = $rule;
        }

        $changed = 0;
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($permissions as $capability => $permission) {
                $rule = $existing[$capability] ?? null;
                if ($permission === null) {
                    // No change selected: remove the rule if there is one.
                    if ($rule) {
                        $rule->delete();
                        $changed++;
                    }
                } else if ($rule) {
                    // Rule exists: update it only if the permission changed.
                    if ((int) $rule->get('permission') !== (int) $permission) {
                        $rule->set('permission', (int) $permission);
                        $rule->update();
                        $changed++;
                    }
                } else {
                    // New rule.
                    $rule = new self(0, (object) [
                        'jobid' => $jobid,
                        'roleid' => $roleid,
                        'capability' => $capability,
                        'permission' => (int) $permission,
                    ]);
                    $rule->create();
                    $changed++;
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Undo all changes of this call and pass the error on.
            $transaction->rollback($e);
        }
        return $changed;
    }
}
