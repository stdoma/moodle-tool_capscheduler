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
use lang_string;

/**
 * A target of a job: one course category or one course.
 *
 * When the job runs, every rule of the job is applied to every target. All
 * targets of a job have the same context level, which is defined by the
 * target level of the job. Besides the targets it contains directly, a job
 * can have patterns that find further targets when it is checked or runs
 * ({@see pattern}); {@see self::get_for_job()} returns both together.
 *
 * Checks on the job and the deactivation of the job on every change are
 * inherited from {@see job_item}.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class target extends job_item {
    /** @var string Database table of this persistent. */
    const TABLE = 'tool_capscheduler_target';

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of a target.
     *
     * Both properties are required.
     *
     * @return array Property definitions as expected by {@see \core\persistent}.
     */
    protected static function define_properties(): array {
        return [
            // Job this target belongs to.
            'jobid' => [
                'type' => PARAM_INT,
            ],
            // Context of the course category or course.
            'contextid' => [
                'type' => PARAM_INT,
            ],
        ];
    }

    /**
     * Validate the context.
     *
     * Three checks, in this order:
     * 1. The context exists.
     * 2. Its level matches the target level of the job (category or course).
     * 3. The job does not contain this context yet. This is also protected by
     *    a unique index, but checking here gives a readable error instead of a
     *    database exception.
     *
     * If the job itself is invalid, only the first check is done, the job
     * error is reported by {@see job_item::validate_jobid()}.
     *
     * @param int $value ID of the context.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_contextid($value) {
        global $DB;

        $context = context::instance_by_id($value, IGNORE_MISSING);
        if (!$context) {
            return new lang_string('error_contextinvalid', 'tool_capscheduler');
        }

        $targetlevel = $this->get_job_targetlevel();
        if ($targetlevel === null) {
            return true;
        }
        if ((int) $context->contextlevel !== $targetlevel) {
            return new lang_string('error_contextlevel', 'tool_capscheduler');
        }

        $select = 'jobid = :jobid AND contextid = :contextid AND id <> :id';
        $params = [
            'jobid' => $this->raw_get('jobid'),
            'contextid' => $value,
            'id' => (int) $this->raw_get('id'),
        ];
        if ($DB->record_exists_select(self::TABLE, $select, $params)) {
            return new lang_string('error_duplicatetarget', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Information about the target.

    /**
     * Get the context of this target.
     *
     * Returns null instead of throwing an exception if the context no longer
     * exists, e.g. because the category or course was deleted. The precheck
     * uses this to report such targets.
     *
     * @return context|null The context, or null if it no longer exists.
     */
    public function get_context(): ?context {
        return context::instance_by_id($this->get('contextid'), IGNORE_MISSING) ?: null;
    }

    /**
     * Get a readable name of this target.
     *
     * Course categories are shown with their full path ("Faculty / Winter
     * term"), courses with their full name. If the category or course no
     * longer exists, a notice with the context ID is returned instead, so
     * lists and the precheck can still show the target.
     *
     * @return string Name of the category or course.
     */
    public function get_display_name(): string {
        $context = $this->get_context();
        if (!$context) {
            return get_string('target_missing', 'tool_capscheduler', $this->get('contextid'));
        }
        if ($context instanceof \context_coursecat) {
            $category = \core_course_category::get($context->instanceid, IGNORE_MISSING, true);
            if ($category) {
                return $category->get_nested_name(false);
            }
        }
        return $context->get_context_name(false);
    }

    /**
     * Get the path of ID numbers of this target.
     *
     * Course categories show the ID numbers of all categories from the top
     * down to the category itself, courses additionally the ID number of the
     * course, e.g. "FAK / SMSB-SoSe26 / SMSB-SoSe26-WPM". Elements without ID
     * number are shown as "–". If no element of the path has an ID number, or
     * the target no longer exists, an empty string is returned.
     *
     * @return string Path of ID numbers, or an empty string.
     */
    public function get_idnumber_path(): string {
        global $DB;

        $context = $this->get_context();
        if (!$context) {
            return '';
        }

        // The course itself is added at the end, its category gives the path above it.
        $courseidnumber = null;
        if ($context instanceof \context_course) {
            $course = $DB->get_record('course', ['id' => $context->instanceid], 'category, idnumber');
            if (!$course) {
                return '';
            }
            $categoryid = $course->category;
            $courseidnumber = (string) $course->idnumber;
        } else {
            $categoryid = $context->instanceid;
        }

        // The path of a category contains the IDs of all categories from the top, e.g. "/3/7/12".
        $path = $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        if ($path === false) {
            return '';
        }
        $ids = array_values(array_filter(explode('/', $path)));
        $idnumbers = $DB->get_records_list('course_categories', 'id', $ids, '', 'id, idnumber');

        $parts = [];
        foreach ($ids as $id) {
            $parts[] = (string) ($idnumbers[$id]->idnumber ?? '');
        }
        if ($courseidnumber !== null) {
            $parts[] = $courseidnumber;
        }
        if (implode('', $parts) === '') {
            return '';
        }
        return implode(' / ', array_map(fn($part) => $part === '' ? '–' : $part, $parts));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Several targets of a job, and the search for new ones.

    /**
     * Get all targets of a job: the targets it contains directly and those its patterns find now.
     *
     * The targets of the job come first, in the order they were added, then
     * the targets of the patterns, in the order of the patterns. A course
     * category or course found more than once is only included once, so a
     * rule is never applied twice to the same context. The targets of the
     * patterns are not saved (ID 0).
     *
     * @param int $jobid ID of the job.
     * @return self[] Targets, keyed by context ID.
     */
    public static function get_for_job(int $jobid): array {
        $targets = [];
        foreach (self::get_records(['jobid' => $jobid], 'id') as $target) {
            $targets[(int) $target->get('contextid')] = $target;
        }
        foreach (pattern::get_records(['jobid' => $jobid], 'id') as $pattern) {
            $targets += $pattern->get_targets();
        }
        return $targets;
    }

    /**
     * Add several contexts to a job at once.
     *
     * Used by the target page, where several categories or courses can be
     * selected together. Contexts the job already contains are skipped, so
     * selecting them again does no harm. All new targets are created in one
     * transaction: if one of them is invalid, none is saved.
     *
     * @param int $jobid ID of the job.
     * @param int[] $contextids IDs of the contexts to add.
     * @return int Number of targets that were actually added.
     */
    public static function add_to_job(int $jobid, array $contextids): int {
        global $DB;

        $existing = $DB->get_fieldset_select(self::TABLE, 'contextid', 'jobid = ?', [$jobid]);
        $new = array_diff(array_unique(array_map('intval', $contextids)), array_map('intval', $existing));

        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($new as $contextid) {
                $target = new self(0, (object) ['jobid' => $jobid, 'contextid' => $contextid]);
                $target->create();
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Undo all targets of this call and pass the error on.
            $transaction->rollback($e);
        }

        return count($new);
    }

    /**
     * Remove several targets from a job at once.
     *
     * Used by the bulk action of the target page. Only targets that really
     * belong to the job are deleted, IDs of other jobs are ignored. All targets
     * are deleted in one transaction, and the job is deactivated (see
     * {@see job_item::after_delete()}).
     *
     * @param int $jobid ID of the job.
     * @param int[] $targetids IDs of the targets to remove.
     * @return int Number of targets that were actually removed.
     */
    public static function delete_from_job(int $jobid, array $targetids): int {
        global $DB;

        $targetids = array_unique(array_map('intval', $targetids));
        if (!$targetids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($targetids, SQL_PARAMS_NAMED);
        $params['jobid'] = $jobid;
        $targets = self::get_records_select("jobid = :jobid AND id $insql", $params);

        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($targets as $target) {
                $target->delete();
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Undo all deletions of this call and pass the error on.
            $transaction->rollback($e);
        }

        return count($targets);
    }

    /**
     * Search course categories or courses that can be added as targets to a job.
     *
     * Searches the level of the job: course categories by name, ID number and
     * ID, courses by full name, short name, ID number and ID. Parts of words
     * are found, upper and lower case does not matter. The ID is only searched
     * if the search text is a number. Categories and courses the job already
     * contains are left out, as well as the front page.
     *
     * The results are unsaved targets of the job, so they can be shown with the
     * same name and path of ID numbers as in the target list.
     *
     * @param int $jobid ID of the job.
     * @param string $query Search text.
     * @param int $limit Maximum number of results.
     * @return array 'targets': results with contextid, name and idnumberpath, sorted by name;
     *               'overflow': whether there are more results than $limit.
     */
    public static function search(int $jobid, string $query, int $limit = 50): array {
        global $DB;

        $query = trim($query);
        if ($query === '') {
            return ['targets' => [], 'overflow' => false];
        }

        $job = new job($jobid);
        $like = '%' . $DB->sql_like_escape($query) . '%';
        $params = ['like1' => $like, 'like2' => $like, 'like3' => $like];

        if ((int) $job->get('targetlevel') === CONTEXT_COURSECAT) {
            $where = [
                $DB->sql_like('i.name', ':like1', false),
                $DB->sql_like('i.idnumber', ':like2', false),
            ];
            $from = '{course_categories} i';
            $params['level'] = CONTEXT_COURSECAT;
            $order = 'i.sortorder';
            $exclude = '';
        } else {
            $where = [
                $DB->sql_like('i.fullname', ':like1', false),
                $DB->sql_like('i.shortname', ':like2', false),
                $DB->sql_like('i.idnumber', ':like3', false),
            ];
            $from = '{course} i';
            $params['level'] = CONTEXT_COURSE;
            $params['siteid'] = SITEID;
            $order = 'i.fullname';
            $exclude = ' AND i.id <> :siteid';
        }
        // A number can also be the ID of the course category or course.
        if (ctype_digit($query)) {
            $where[] = 'i.id = :id';
            $params['id'] = (int) $query;
        }

        // Leave out what the job already contains.
        $existing = $DB->get_fieldset_select(self::TABLE, 'contextid', 'jobid = ?', [$jobid]);
        if ($existing) {
            [$notinsql, $notinparams] = $DB->get_in_or_equal($existing, SQL_PARAMS_NAMED, 'ex', false);
            $exclude .= " AND ctx.id $notinsql";
            $params += $notinparams;
        }

        $sql = "SELECT ctx.id
                FROM $from
                JOIN {context} ctx ON ctx.instanceid = i.id AND ctx.contextlevel = :level
                WHERE (" . implode(' OR ', $where) . ")$exclude
                ORDER BY $order";
        // One more than the limit is read, only to know whether there are more results (overflow).
        $contextids = array_keys($DB->get_records_sql($sql, $params, 0, $limit + 1));

        // Build the results, keyed by context ID, and sort them by name like the target list.
        $targets = [];
        $names = [];
        foreach (array_slice($contextids, 0, $limit) as $contextid) {
            $target = new self(0, (object) ['jobid' => $jobid, 'contextid' => $contextid]);
            $targets[$contextid] = (object) [
                'contextid' => (int) $contextid,
                'name' => $target->get_display_name(),
                'idnumberpath' => $target->get_idnumber_path(),
            ];
            $names[$contextid] = $targets[$contextid]->name;
        }
        \core_collator::asort($names);
        $sorted = [];
        foreach (array_keys($names) as $contextid) {
            $sorted[] = $targets[$contextid];
        }

        return ['targets' => $sorted, 'overflow' => count($contextids) > $limit];
    }
}
