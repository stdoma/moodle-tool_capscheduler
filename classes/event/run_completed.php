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

namespace tool_capscheduler\event;

use tool_capscheduler\local\run;

/**
 * Event: a run of a job finished, with any status.
 *
 * Triggered by {@see run::finish()}, so it is logged for every kind of run:
 * scheduled, started by hand, undo and reverse runs. The object is the run.
 *
 * Additional data (other):
 * - jobid: ID of the job
 * - status: final status of the run, one of the run::STATUS_* constants
 * - origin: how the run was started, one of the run::ORIGIN_* constants
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_completed extends \core\event\base {
    /** @var string[] Status of the run in the description, keyed by run::STATUS_* constant. */
    private const STATUS_NAMES = [
        run::STATUS_SUCCESS => 'successful',
        run::STATUS_FAILED => 'failed',
        run::STATUS_MISSED => 'missed',
        run::STATUS_ABORTED => 'aborted',
    ];

    /** @var string[] Origin of the run in the description, keyed by run::ORIGIN_* constant. */
    private const ORIGIN_NAMES = [
        run::ORIGIN_SCHEDULE => 'by the schedule',
        run::ORIGIN_MANUAL => 'by hand',
        run::ORIGIN_UNDO => 'as undo',
        run::ORIGIN_CLI => 'on the command line',
    ];

    /**
     * Set the basic data of the event.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = run::TABLE;
    }

    /**
     * Create the event for a finished run.
     *
     * @param run $run The finished run.
     * @return self The event, not triggered yet.
     */
    public static function create_from_run(run $run): self {
        return self::create([
            'objectid' => $run->get('id'),
            'context' => \context_system::instance(),
            'other' => [
                'jobid' => (int) $run->get('jobid'),
                'status' => (int) $run->get('status'),
                'origin' => (int) $run->get('origin'),
            ],
        ]);
    }

    /**
     * Get the name of the event.
     *
     * @return string Name of the event.
     */
    public static function get_name() {
        return get_string('event_run_completed', 'tool_capscheduler');
    }

    /**
     * Get the description of the event.
     *
     * @return string Description of the event, in English.
     */
    public function get_description() {
        $status = self::STATUS_NAMES[$this->other['status']] ?? $this->other['status'];
        $origin = self::ORIGIN_NAMES[$this->other['origin']] ?? $this->other['origin'];
        return "The run with id '{$this->objectid}' of the job with id '{$this->other['jobid']}', started {$origin} " .
            "by the user with id '{$this->userid}', finished: {$status}.";
    }

    /**
     * Get the run in the history of its job.
     *
     * @return \moodle_url The page with the changes of the run.
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/capscheduler/history.php', [
            'jobid' => $this->other['jobid'],
            'runid' => $this->objectid,
        ]);
    }

    /**
     * Check that the additional data is complete.
     *
     * @throws \coding_exception If a value is missing.
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['jobid', 'status', 'origin'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * Runs are not part of course backups, so the object is not mapped when logs are restored.
     *
     * @return array Mapping of the object ID.
     */
    public static function get_objectid_mapping() {
        return ['db' => run::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * The job in the additional data is not part of course backups either.
     *
     * @return bool False, nothing to map.
     */
    public static function get_other_mapping() {
        return false;
    }
}
