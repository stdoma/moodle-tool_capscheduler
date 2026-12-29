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
 * Filter for the rule table of the capability scheduler.
 *
 * Hides all capability rows that do not match the search text, and
 * optionally all rows without a rule. Component heading rows are only shown
 * while at least one of their capabilities is visible. Hidden rows stay in the
 * form, so saving is not affected by the filter.
 *
 * The module also colours every second visible row within a component
 * (CSS class tool-capscheduler-stripe). This is done here and not in CSS,
 * because the stripes have to start again after each component heading and
 * must skip rows hidden by the filter.
 *
 * When a radio button is changed, data-rule of the row is updated at once, so
 * the row is highlighted as soon as a permission is chosen, before saving.
 *
 * The module also watches the form for unsaved changes (core_form/changechecker),
 * so leaving the page, e.g. by switching the role, asks for confirmation first.
 *
 * The table rows carry the data the filter works with:
 * - data-type="component" marks a component heading row,
 * - data-search holds the lower case text to search in,
 * - data-rule="1" marks a capability that has a rule.
 *
 * @module     tool_capscheduler/rule_filter
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {watchForm} from 'core_form/changechecker';

const SELECTORS = {
    RADIO: 'input[type="radio"]',
    TEXT: '[data-region="tool_capscheduler-rule-filter"]',
    RULESONLY: '[data-region="tool_capscheduler-rule-filter-rulesonly"]',
    TABLE: '.tool-capscheduler-rules',
};

/** CSS class for every second visible row within a component. */
const STRIPE_CLASS = 'tool-capscheduler-stripe';

/**
 * Show or hide the rows of the table according to the filter settings and set the stripes.
 *
 * @param {HTMLTableElement} table The rule table.
 * @param {string} text Search text entered by the user.
 * @param {boolean} rulesonly Whether only capabilities with a rule are shown.
 */
const applyFilter = (table, text, rulesonly) => {
    const search = text.trim().toLowerCase();
    let heading = null;
    let headingHasMatch = false;
    let visibleInGroup = 0;

    /**
     * Show the current component heading only if one of its capabilities is visible.
     */
    const finishHeading = () => {
        if (heading) {
            heading.hidden = !headingHasMatch;
        }
    };

    table.querySelectorAll('tbody tr').forEach((row) => {
        if (row.dataset.type === 'component') {
            finishHeading();
            heading = row;
            headingHasMatch = false;
            visibleInGroup = 0;
            return;
        }
        const matchesText = search === '' || (row.dataset.search || '').includes(search);
        const matchesRule = !rulesonly || row.dataset.rule === '1';
        row.hidden = !(matchesText && matchesRule);
        if (!row.hidden) {
            headingHasMatch = true;
            // Every second visible row within a component gets a light background.
            row.classList.toggle(STRIPE_CLASS, visibleInGroup % 2 === 1);
            visibleInGroup++;
        }
    });
    finishHeading();
};

/**
 * Mark a row as "has a rule" as soon as a permission other than "No change" is chosen.
 *
 * The row is not filtered again here, so it does not disappear while the user is still working on it.
 *
 * @param {Event} event Change event from the table.
 */
const markRule = (event) => {
    const radio = event.target.closest(SELECTORS.RADIO);
    if (!radio) {
        return;
    }
    radio.closest('tr').dataset.rule = radio.value === 'none' ? '0' : '1';
};

/**
 * Initialise the filter: set the stripes once and react to the search field, the checkbox and the radio buttons.
 */
export const init = () => {
    // Warn before leaving the page with unsaved changes, e.g. when switching the role.
    // This is the change checker of Moodle forms; saving the form resets it.
    const form = document.getElementById('tool-capscheduler-rules-form');
    if (form) {
        watchForm(form);
    }

    const textInput = document.querySelector(SELECTORS.TEXT);
    const rulesOnlyInput = document.querySelector(SELECTORS.RULESONLY);
    const table = document.querySelector(SELECTORS.TABLE);
    if (!textInput || !rulesOnlyInput || !table) {
        return;
    }

    const update = () => applyFilter(table, textInput.value, rulesOnlyInput.checked);
    textInput.addEventListener('input', update);
    rulesOnlyInput.addEventListener('change', update);
    table.addEventListener('change', markRule);
    update();
};
