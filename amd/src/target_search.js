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
 * Search for the target form: course categories or courses by name, ID number and ID.
 *
 * Used by the autocomplete field of the target form ('ajax' option). The
 * autocomplete calls transport() for every search text and shows what
 * processResults() returns. The job and the text for too many results are
 * read from the data attributes of the field (data-jobid, data-overflow).
 *
 * Each result shows the name and, below it in small, the path of ID
 * numbers, like the list of targets.
 *
 * @module     tool_capscheduler/target_search
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Escape a text for use in HTML.
 *
 * @param {string} text Plain text.
 * @returns {string} Escaped text.
 */
const escapeHtml = (text) => {
    const element = document.createElement('span');
    element.textContent = text;
    return element.innerHTML;
};

/**
 * Ask the web service for course categories or courses matching the search text.
 *
 * @param {string} selector Selector of the autocomplete field.
 * @param {string} query Search text.
 * @param {Function} success Called with the result of the web service.
 * @param {Function} failure Called with the error.
 */
export const transport = (selector, query, success, failure) => {
    const element = document.querySelector(selector);
    Ajax.call([{
        methodname: 'tool_capscheduler_search_targets',
        args: {
            jobid: parseInt(element.dataset.jobid, 10),
            query: query,
        },
    }])[0].then((result) => {
        success(result);
        return result;
    }).catch(failure);
};

/**
 * Turn the result of the web service into the entries of the autocomplete.
 *
 * With too many results a text is returned instead, which the autocomplete
 * shows in place of the list.
 *
 * @param {string} selector Selector of the autocomplete field.
 * @param {Object} result Result of the web service: targets and overflow.
 * @returns {Array|string} Entries with value and label, or the text for too many results.
 */
export const processResults = (selector, result) => {
    if (result.overflow) {
        return document.querySelector(selector).dataset.overflow;
    }
    return result.targets.map((target) => {
        // The name is already formatted for HTML by the server (format_string), so it is not escaped again;
        // otherwise "&" in a name would show as "&amp;".
        let label = target.name;
        if (target.idnumberpath) {
            label += '<br><small class="text-muted">' + escapeHtml(target.idnumberpath) + '</small>';
        }
        return {value: target.contextid, label: label};
    });
};
