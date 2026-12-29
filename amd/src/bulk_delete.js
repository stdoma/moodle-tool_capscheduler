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
 * Confirmation modal for the bulk delete action of a table with checkboxes.
 *
 * Used on the targets and the folders page. The form contains a hidden field
 * "confirm" with the value 0. On submit, a modal asks for confirmation; only
 * after confirming, "confirm" is set to 1 and the form is sent. Without
 * JavaScript, the page shows its own confirmation page instead.
 *
 * The confirmation text gets an object with "count" (number of selected rows)
 * and "jobs" (sum of the data-jobs attributes of the selected checkboxes).
 *
 * If the form has a select "bulkaction" with further actions (e.g. on the
 * holidays page), only the action "delete" is confirmed.
 *
 * @module     tool_capscheduler/bulk_delete
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {saveCancelPromise} from 'core/notification';

/**
 * Ask for confirmation before the bulk delete form is sent.
 *
 * @param {string} formId ID of the form with the checkboxes.
 * @param {string} stringKey Key of the confirmation text in tool_capscheduler.
 */
export const init = (formId, stringKey) => {
    const form = document.getElementById(formId);
    if (!form) {
        return;
    }

    form.addEventListener('submit', (event) => {
        const confirm = form.querySelector('input[name="confirm"]');
        const action = form.querySelector('select[name="bulkaction"]');
        if (confirm.value === '1' || (action && action.value !== 'delete')) {
            return;
        }
        event.preventDefault();

        const selected = form.querySelectorAll('input[data-toggle="target"]:checked');
        let jobs = 0;
        selected.forEach((checkbox) => {
            jobs += parseInt(checkbox.dataset.jobs || '0', 10);
        });

        saveCancelPromise(
            getString('confirm', 'core'),
            getString(stringKey, 'tool_capscheduler', {count: selected.length, jobs: jobs}),
            getString('delete', 'core')
        ).then(() => {
            confirm.value = '1';
            form.submit();
            return;
        }).catch(() => {
            // Cancelled: nothing to do.
        });
    });
};
