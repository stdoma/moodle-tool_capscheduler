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

use context_system;

/**
 * Who may view and who may change the jobs of the capability scheduler.
 *
 * A job can give any role any capability, also capabilities that make a
 * user a site administrator in effect. So only site administrators may
 * change anything: create, edit, activate, run, undo, import and archive
 * jobs, and manage the folders and holidays.
 *
 * Other users can be given the capability tool/capscheduler:view in the
 * system context. They see the job list, the targets, rules, precheck and
 * history of every job and the holidays, and can export jobs, but every
 * page opens read-only for them. They can also be selected as recipients of
 * the notifications of a job.
 *
 * The pages ask {@see self::can_manage()} or {@see self::is_readonly()} to
 * hide the actions; requests that would change something are rejected with
 * {@see self::require_manage()} or {@see self::require_change()} as well,
 * so hiding them is not the only protection.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var string Capability to view the jobs, in the system context. */
    const CAPABILITY_VIEW = 'tool/capscheduler:view';

    // ----------------------------------------------------------------------------------------------------------------
    // Checks.

    /**
     * Check whether a user can view the jobs: site administrators and users with the capability to view.
     *
     * @param int|null $userid ID of the user, null for the current user.
     * @return bool True if the user can view the jobs.
     */
    public static function can_view(?int $userid = null): bool {
        return is_siteadmin($userid) || has_capability(self::CAPABILITY_VIEW, context_system::instance(), $userid);
    }

    /**
     * Check whether the current user can change jobs, folders and holidays: only site administrators.
     *
     * @return bool True if the current user is a site administrator.
     */
    public static function can_manage(): bool {
        return is_siteadmin();
    }

    /**
     * Check whether a job can only be viewed by the current user.
     *
     * This is the case for archived jobs, which must be restored first, and
     * for all jobs if the current user is no site administrator.
     *
     * @param job|null $job The job, null for a new job.
     * @return bool True if the job can only be viewed.
     */
    public static function is_readonly(?job $job): bool {
        return !self::can_manage() || ($job && $job->get('archived'));
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Requirements.

    /**
     * Stop the request if the current user is no site administrator.
     *
     * @throws \moodle_exception If the current user may not change anything.
     */
    public static function require_manage(): void {
        if (!self::can_manage()) {
            throw new \moodle_exception('error_nomanage', 'tool_capscheduler');
        }
    }

    /**
     * Stop the request if the current user may not change the job.
     *
     * Used by the pages of a job when a request would change it: the error
     * says why, either missing rights or an archived job.
     *
     * @param job $job The job.
     * @throws \moodle_exception If the current user is no site administrator or the job is archived.
     */
    public static function require_change(job $job): void {
        self::require_manage();
        if ($job->get('archived')) {
            throw new \moodle_exception('error_jobarchived', 'tool_capscheduler');
        }
    }
}
