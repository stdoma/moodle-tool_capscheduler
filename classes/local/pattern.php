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
 * A pattern target of a job: all course categories or courses whose ID number or short name matches.
 *
 * Every semester gets new course categories, e.g. "SMSB-WiSe26" and
 * "SMSB-WiSe26-WPM". Instead of adding them one by one, a job can have a
 * pattern such as "SMSB-WiSe26*" or "*-WiSe26-*". Two placeholders can be
 * used anywhere in the pattern: "*" for any number of characters (also
 * none) and "?" for exactly one character. Upper and lower case does not
 * matter. For the next semester, the pattern is changed once by hand.
 *
 * Course categories are compared by their ID number, courses by their ID
 * number or short name ({@see self::FIELD_IDNUMBER}, {@see self::FIELD_SHORTNAME});
 * names are never compared, so information categories with a similar name
 * are not found by accident. All course categories or courses of the site
 * are searched, from the top. Items without ID number or short name are
 * never found.
 *
 * The pattern is resolved whenever the job is checked or runs, so course
 * categories or courses created later are found as well
 * ({@see self::get_targets()}). Together with the targets the job contains
 * directly, they are the targets of the job, see {@see target::get_for_job()}.
 *
 * Checks on the job and the deactivation of the job on every change are
 * inherited from {@see job_item}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pattern extends job_item {
    /** @var string Database table of this persistent. */
    const TABLE = 'tool_capscheduler_pattern';

    /** @var string The pattern is compared with the ID number. */
    const FIELD_IDNUMBER = 'idnumber';

    /** @var string The pattern is compared with the short name, only for courses. */
    const FIELD_SHORTNAME = 'shortname';

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of a pattern.
     *
     * @return array Property definitions as expected by {@see \core\persistent}.
     */
    protected static function define_properties(): array {
        return [
            // Job this pattern belongs to.
            'jobid' => [
                'type' => PARAM_INT,
            ],
            // Field the pattern is compared with.
            'field' => [
                'type' => PARAM_ALPHA,
                'choices' => [self::FIELD_IDNUMBER, self::FIELD_SHORTNAME],
                'default' => self::FIELD_IDNUMBER,
            ],
            // The pattern, with * and ? as placeholders.
            'pattern' => [
                'type' => PARAM_TEXT,
            ],
        ];
    }

    /**
     * Validate the field: course categories have no short name.
     *
     * @param string $value The field.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_field($value) {
        $targetlevel = $this->get_job_targetlevel();
        if ($targetlevel !== null && !array_key_exists($value, self::get_field_options($targetlevel))) {
            return new lang_string('error_patternfield', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the pattern.
     *
     * The pattern must contain at least one character that is no placeholder,
     * so "*" alone cannot select all course categories or courses of the site.
     * The job must not contain the same pattern for the same field yet; this
     * is also protected by a unique index, but checking here gives a readable
     * error instead of a database exception.
     *
     * @param string $value The pattern.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_pattern($value) {
        global $DB;

        if (trim(str_replace(['*', '?'], '', (string) $value)) === '') {
            return new lang_string('error_patternempty', 'tool_capscheduler');
        }
        if (\core_text::strlen($value) > 255) {
            return new lang_string('error_patternlength', 'tool_capscheduler');
        }

        $select = 'jobid = :jobid AND field = :field AND pattern = :pattern AND id <> :id';
        $params = [
            'jobid' => $this->raw_get('jobid'),
            'field' => $this->raw_get('field'),
            'pattern' => $value,
            'id' => (int) $this->raw_get('id'),
        ];
        if ($DB->record_exists_select(self::TABLE, $select, $params)) {
            return new lang_string('error_duplicatepattern', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Hooks of persistent.

    /**
     * Hook called by persistent before validation: spaces around the pattern are removed.
     */
    protected function before_validate() {
        $this->raw_set('pattern', trim((string) $this->raw_get('pattern')));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Information about the pattern.

    /**
     * Get the fields a pattern can be compared with at a target level.
     *
     * @param int $targetlevel CONTEXT_COURSECAT or CONTEXT_COURSE.
     * @return string[] Names of the fields, keyed by FIELD_* constant.
     */
    public static function get_field_options(int $targetlevel): array {
        $options = [self::FIELD_IDNUMBER => get_string('pattern_field_idnumber', 'tool_capscheduler')];
        if ($targetlevel === CONTEXT_COURSE) {
            $options[self::FIELD_SHORTNAME] = get_string('pattern_field_shortname', 'tool_capscheduler');
        }
        return $options;
    }

    /**
     * Get a readable label of the pattern, e.g. "SMSB-WiSe26* (ID number)".
     *
     * @return string Plain text label.
     */
    public function get_label(): string {
        $fields = self::get_field_options(CONTEXT_COURSE);
        return get_string('pattern_label', 'tool_capscheduler', (object) [
            'pattern' => $this->get('pattern'),
            'field' => $fields[$this->get('field')] ?? $this->get('field'),
        ]);
    }

    /**
     * Convert a pattern with * and ? into a pattern for SQL LIKE.
     *
     * Characters with a meaning in LIKE (% and _) are escaped first, so they
     * are found as they are; then * becomes % and ? becomes _.
     *
     * @param string $pattern The pattern.
     * @return string Pattern for {@see \moodle_database::sql_like()}.
     */
    public static function to_like(string $pattern): string {
        global $DB;
        return strtr($DB->sql_like_escape($pattern), ['*' => '%', '?' => '_']);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Several patterns of a job.

    /**
     * Remove several patterns from a job at once.
     *
     * Used by the bulk action of the target page, together with
     * {@see target::delete_from_job()}. Only patterns that really belong to
     * the job are deleted, IDs of other jobs are ignored. All patterns are
     * deleted in one transaction, and the job is deactivated (see
     * {@see job_item::after_delete()}).
     *
     * @param int $jobid ID of the job.
     * @param int[] $patternids IDs of the patterns to remove.
     * @return int Number of patterns that were actually removed.
     */
    public static function delete_from_job(int $jobid, array $patternids): int {
        global $DB;

        $patternids = array_unique(array_map('intval', $patternids));
        if (!$patternids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($patternids, SQL_PARAMS_NAMED);
        $params['jobid'] = $jobid;
        $patterns = self::get_records_select("jobid = :jobid AND id $insql", $params);

        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($patterns as $pattern) {
                $pattern->delete();
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Undo all deletions of this call and pass the error on.
            $transaction->rollback($e);
        }

        return count($patterns);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Resolving the pattern.

    /**
     * Get the course categories or courses that match the pattern now.
     *
     * The results are unsaved targets of the job, so they can be handled like
     * the targets the job contains directly. The front page is never found.
     *
     * @return target[] Targets, keyed by context ID, in the order of the course categories or by course name.
     */
    public function get_targets(): array {
        global $DB;

        $jobid = (int) $this->get('jobid');
        $targetlevel = (int) $DB->get_field(job::TABLE, 'targetlevel', ['id' => $jobid], MUST_EXIST);
        $params = ['pattern' => self::to_like($this->get('pattern'))];
        if ($targetlevel === CONTEXT_COURSECAT) {
            $from = '{course_categories} i';
            $field = 'i.idnumber';
            $params['level'] = CONTEXT_COURSECAT;
            $order = 'i.sortorder';
            $exclude = '';
        } else {
            $from = '{course} i';
            $field = $this->get('field') === self::FIELD_SHORTNAME ? 'i.shortname' : 'i.idnumber';
            $params['level'] = CONTEXT_COURSE;
            $params['siteid'] = SITEID;
            $order = 'i.fullname';
            $exclude = ' AND i.id <> :siteid';
        }

        $sql = "SELECT ctx.id
                FROM $from
                JOIN {context} ctx ON ctx.instanceid = i.id AND ctx.contextlevel = :level
                WHERE $field <> '' AND " . $DB->sql_like($field, ':pattern', false) . "$exclude
                ORDER BY $order";
        $targets = [];
        foreach (array_keys($DB->get_records_sql($sql, $params)) as $contextid) {
            $targets[(int) $contextid] = new target(0, (object) ['jobid' => $jobid, 'contextid' => (int) $contextid]);
        }
        return $targets;
    }

    /**
     * Get the names of the course categories or courses that match the pattern now, sorted.
     *
     * @return string[] Names, see {@see target::get_display_name()}.
     */
    public function get_target_names(): array {
        $names = array_map(fn(target $target): string => $target->get_display_name(), $this->get_targets());
        \core_collator::asort($names);
        return array_values($names);
    }
}
