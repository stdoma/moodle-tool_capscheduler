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

/**
 * Disable the fields of fixed run times without tick when the job form is loaded.
 *
 * The run times are repeated date and time fields that are also hidden
 * depending on the schedule type. The form dependencies of Moodle enable
 * their fields whenever they are shown, and only disable them again when the
 * checkbox is changed. So the lock is set here on load and after every change
 * of the schedule type; the checkbox itself is handled by the form dependencies.
 *
 * @module     tool_capscheduler/runtimes
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Disable every run time whose checkbox is not ticked: its selects and its calendar link.
 */
const lockUnticked = () => {
    const checkboxes = document.querySelectorAll('input[type="checkbox"][name^="runtimes["][name$="[enabled]"]');
    checkboxes.forEach((checkbox) => {
        if (checkbox.checked) {
            return;
        }
        // All parts of the run time except the checkbox: the selects and the calendar link.
        const prefix = checkbox.name.replace('[enabled]', '');
        document.querySelectorAll(`[name^="${prefix}["]`).forEach((element) => {
            if (element !== checkbox) {
                element.setAttribute('disabled', 'disabled');
            }
        });
    });
};

/**
 * Lock the run times on load and again after every change of the schedule type.
 *
 * Showing the run times enables their fields again, so the lock is set once
 * more after the form dependencies have handled the change.
 */
export const init = () => {
    lockUnticked();

    const scheduletype = document.querySelector('select[name="scheduletype"]');
    if (scheduletype) {
        scheduletype.addEventListener('change', () => setTimeout(lockUnticked, 0));
    }
};
