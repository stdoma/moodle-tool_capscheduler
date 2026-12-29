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
 * Rows of a table that can be expanded to show details below them.
 *
 * Used by the history of a job (changes of a run) and by the confirmation
 * pages for running and activating jobs (errors and warnings of the
 * precheck). Every row has an arrow that shows or hides a row with the
 * details below it (see page_helper::details_toggle() and details_row()).
 * The details are loaded from the server the first time the row is expanded,
 * by the fragment named in the arrow (lib.php), and kept afterwards. So the
 * page itself stays fast also with many rows.
 *
 * The arrows are hidden in the HTML and shown here, because they need
 * JavaScript. Without it, the pages offer a link to the details instead.
 *
 * @module     tool_capscheduler/expandable_rows
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Fragment from 'core/fragment';
import Notification from 'core/notification';
import Templates from 'core/templates';

/** Arrows to expand a row. */
const TOGGLE = '[data-action="tool_capscheduler-toggle-details"]';

/**
 * Load the details into their row.
 *
 * @param {HTMLTableRowElement} row Row for the details.
 * @param {number} contextid ID of the system context, for the fragment API.
 * @param {string} fragment Name of the fragment in lib.php.
 * @param {string} id ID given to the fragment, e.g. of the run or the job.
 */
const loadDetails = (row, contextid, fragment, id) => {
    const region = row.querySelector('[data-region="details"]');
    row.dataset.loaded = '1';
    Fragment.loadFragment('tool_capscheduler', fragment, contextid, {id: id})
        .then((html, js) => {
            Templates.replaceNodeContents(region, html, js);
            return;
        })
        .catch((error) => {
            // Allow another try with the next click.
            delete row.dataset.loaded;
            Notification.exception(error);
        });
};

/**
 * Show the arrows and react to clicks on them.
 *
 * @param {number} contextid ID of the system context, for the fragment API.
 */
export const init = (contextid) => {
    document.querySelectorAll(TOGGLE).forEach((button) => button.classList.remove('d-none'));

    document.addEventListener('click', (event) => {
        const button = event.target.closest(TOGGLE);
        if (!button) {
            return;
        }
        event.preventDefault();
        const row = document.getElementById(button.getAttribute('aria-controls'));
        const expanded = button.getAttribute('aria-expanded') === 'true';

        button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        row.hidden = expanded;
        if (!expanded && !row.dataset.loaded) {
            loadDetails(row, contextid, button.dataset.fragment, button.dataset.id);
        }
    });
};
