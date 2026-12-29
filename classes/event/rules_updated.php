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

/**
 * Event: the rules of a role in a job were changed on the rule page.
 *
 * Additional data (other):
 * - roleid: ID of the role
 * - changed: number of created, changed and removed rules
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rules_updated extends job_base {
    /**
     * Get the name of the event.
     *
     * @return string Name of the event.
     */
    public static function get_name() {
        return get_string('event_rules_updated', 'tool_capscheduler');
    }

    /**
     * Get the description of the event.
     *
     * @return string Description of the event, in English.
     */
    public function get_description() {
        $roleid = $this->other['roleid'];
        $changed = (int) ($this->other['changed'] ?? 0);
        return "The user with id '{$this->userid}' changed {$changed} rules of the role with id '{$roleid}' in" .
            " the job with id '{$this->objectid}'.";
    }

    /**
     * Get the rule page of the job, with the role.
     *
     * @return \moodle_url|null The page.
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/capscheduler/rules.php', [
            'jobid' => $this->objectid,
            'roleid' => $this->other['roleid'],
        ]);
    }

    /**
     * Check that the additional data is complete.
     *
     * @throws \coding_exception If a value is missing.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['roleid'])) {
            throw new \coding_exception('The \'roleid\' value must be set in other.');
        }
    }
}
