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
 * Actions on several selected rows in a sticky footer.
 *
 * Used on the job list, the folder and target pages and the preview of the
 * import. The footer shows the number of selected rows; its button is
 * enabled as soon as at least one row (and an action, if there is a select
 * for it) is selected.
 *
 * On the job list, the checkboxes are part of the report and not inside the
 * form. Their IDs are added to the form as hidden fields "ids[]" on submit,
 * and the form is hidden in the HTML (class d-none) because it does not work
 * without JavaScript. On the folder page, the checkboxes are inside the form,
 * so nothing has to be added and the form works without JavaScript as well.
 *
 * @module     tool_capscheduler/bulk_actions
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/** Checkboxes of the rows of the report (not the one for "Select all"). */
const REPORT_ROWS = 'input[name="report-select-row[]"][data-toggle="target"]';

/**
 * Set up the form in the sticky footer.
 *
 * @param {string} formId ID of the form.
 * @param {string} rows Selector of the checkboxes of the rows.
 * @param {boolean} collect Whether to add the selected rows to the form as hidden fields "ids[]".
 */
export const init = (formId, rows = REPORT_ROWS, collect = true) => {
    const form = document.getElementById(formId);
    if (!form) {
        return;
    }
    const count = form.querySelector('[data-region="count"]');
    const select = form.querySelector('select[name="bulkaction"]');
    const button = form.querySelector('[data-region="apply"]');

    /**
     * Get the checkboxes of the selected rows.
     *
     * @returns {HTMLInputElement[]} Selected checkboxes.
     */
    const getSelected = () => Array.from(document.querySelectorAll(rows)).filter((checkbox) => checkbox.checked);

    /**
     * Update the number of selected rows and the state of the button.
     */
    const update = () => {
        const selected = getSelected().length;
        button.disabled = selected === 0 || (select !== null && select.value === '');
        getString('bulk_count', 'tool_capscheduler', selected).then((text) => {
            count.textContent = text;
            return;
        }).catch(() => {
            // The number stays as it is.
        });
    };

    // Forms that need JavaScript are hidden in the HTML and shown here.
    if (form.classList.contains('d-none')) {
        form.classList.remove('d-none');
        form.classList.add('d-flex');
    }

    // Changes of the checkboxes and of the action. "Select all" changes the other checkboxes
    // after this event, so the update waits for it.
    document.addEventListener('change', () => setTimeout(update, 0));
    // Sorting, filtering and paging reload the rows of the report.
    document.addEventListener('core_table/dynamic:tableContentRefreshed', update);

    if (collect) {
        form.addEventListener('submit', () => {
            form.querySelectorAll('input[name="ids[]"]').forEach((input) => input.remove());
            getSelected().forEach((checkbox) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = checkbox.value;
                form.appendChild(input);
            });
        });
    }

    update();
};
