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

use core\persistent;
use lang_string;

/**
 * Common base class for everything that belongs to a job: targets and rules.
 *
 * Targets and rules share the same behaviour towards their job, which is
 * implemented here once:
 *
 * - The job must exist and must not be a reverse job. Reverse jobs have
 *   entries instead of targets and rules, see {@see reverse}.
 * - The job must not be archived. Archived jobs can only be viewed; they have
 *   to be restored before their targets or rules can be changed.
 * - Every create, update or delete deactivates the job, because the
 *   configuration of the job has changed.
 *
 * Subclasses define their table and properties as usual for a persistent and
 * must contain the property jobid.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class job_item extends persistent {
    // ----------------------------------------------------------------------------------------------------------------
    // Validation.

    /**
     * Validate the job.
     *
     * Called automatically by persistent before saving. The job must exist,
     * must not be a reverse job and must not be archived.
     *
     * @param int $value ID of the job.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_jobid($value) {
        global $DB;

        $job = $DB->get_record(job::TABLE, ['id' => $value], 'id, reverseofjobid, archived');
        if (!$job) {
            return new lang_string('error_jobinvalid', 'tool_capscheduler');
        }
        // 0 also marks a reverse job, whose original was deleted.
        if ($job->reverseofjobid !== null) {
            return new lang_string('error_reversejobcontent', 'tool_capscheduler');
        }
        if (!empty($job->archived)) {
            return new lang_string('error_jobarchived', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Hooks of persistent, in the order they are called when saving or deleting.

    /**
     * Hook called by persistent after a new item was inserted.
     *
     * Deactivates the job, because its configuration has changed.
     */
    protected function after_create() {
        job::deactivate($this->get('jobid'));
    }

    /**
     * Hook called by persistent after an item was updated.
     *
     * Deactivates the job, because its configuration has changed.
     *
     * @param bool $result Whether the update was successful.
     */
    protected function after_update($result) {
        if ($result) {
            job::deactivate($this->get('jobid'));
        }
    }

    /**
     * Hook called by persistent before an item is deleted.
     *
     * Deleting is not covered by the validation, so the archive is checked
     * here: items of an archived job cannot be removed.
     *
     * @throws \moodle_exception If the job is archived.
     */
    protected function before_delete() {
        global $DB;

        if ($DB->get_field(job::TABLE, 'archived', ['id' => $this->get('jobid')])) {
            throw new \moodle_exception('error_jobarchived', 'tool_capscheduler');
        }
    }

    /**
     * Hook called by persistent after an item was deleted.
     *
     * Deactivates the job, because its configuration has changed.
     *
     * @param bool $result Whether the delete was successful.
     */
    protected function after_delete($result) {
        if ($result) {
            job::deactivate($this->get('jobid'));
        }
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers for the subclasses.

    /**
     * Get the target level of the job this item belongs to.
     *
     * Used by the validation of subclasses, e.g. to check that a context or a
     * capability matches the level of the job.
     *
     * @return int|null CONTEXT_COURSECAT or CONTEXT_COURSE, or null if the job does not exist.
     */
    protected function get_job_targetlevel(): ?int {
        global $DB;

        $level = $DB->get_field(job::TABLE, 'targetlevel', ['id' => $this->raw_get('jobid')]);
        return $level === false ? null : (int) $level;
    }
}
