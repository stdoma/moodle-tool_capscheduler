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

use stdClass;

/**
 * The log of the single permission changes of a run.
 *
 * Every row says for one target, role and capability which permission was
 * set before the run, which one the run set, and how it went. The old value
 * is the base for undoing a run later.
 *
 * A run can change many permissions (every rule on every target), so the
 * rows are written together and not as persistents one by one.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class change {
    /** @var string Database table of the changes. */
    const TABLE = 'tool_capscheduler_change';

    /** @var int The permission was changed. */
    const RESULT_CHANGED = 0;

    /** @var int The permission had the new value already. */
    const RESULT_UNCHANGED = 1;

    /** @var int The change was skipped, e.g. because the target no longer exists. */
    const RESULT_SKIPPED = 2;

    /** @var int The change failed. */
    const RESULT_ERROR = 3;

    // ----------------------------------------------------------------------------------------------------------------
    // Writing.

    /**
     * Log the changes of a run.
     *
     * The number of changes per result is returned, so it can be kept in the
     * run ({@see run::set_counts()}): the summary of a run is still needed
     * when the single changes were deleted at the end of the retention period.
     *
     * @param int $runid ID of the run.
     * @param stdClass[] $changes Changes with contextid, roleid, capability, oldpermission,
     *     newpermission, result and optional message.
     * @return int[] Number of changes, keyed by RESULT_* constant; every result is included.
     */
    public static function add(int $runid, array $changes): array {
        global $DB;

        $counts = array_fill_keys(
            [self::RESULT_CHANGED, self::RESULT_UNCHANGED, self::RESULT_SKIPPED, self::RESULT_ERROR],
            0
        );

        $records = [];
        foreach ($changes as $change) {
            $records[] = (object) [
                'runid' => $runid,
                'contextid' => (int) $change->contextid,
                'roleid' => (int) $change->roleid,
                'capability' => (string) $change->capability,
                'oldpermission' => (int) $change->oldpermission,
                'newpermission' => (int) $change->newpermission,
                'result' => (int) $change->result,
                'message' => $change->message ?? null,
            ];
            $counts[(int) $change->result]++;
        }
        if ($records) {
            $DB->insert_records(self::TABLE, $records);
        }
        return $counts;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Reading.

    /**
     * Get the changes of a run, all or a part of them for paging.
     *
     * @param int $runid ID of the run.
     * @param int $offset Number of changes to skip.
     * @param int $limit Maximum number of changes, 0 for all.
     * @return stdClass[] Changes in the order they were made, keyed by ID.
     */
    public static function get_for_run(int $runid, int $offset = 0, int $limit = 0): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['runid' => $runid], 'id', '*', $offset, $limit);
    }
}
