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
 * Activation dialogue of the job list, with the result of the precheck.
 *
 * Clicking the activate icon of a job runs the precheck on the server (web
 * service tool_capscheduler_precheck_summary) and shows the result in a modal:
 * - no problems: the job can be activated,
 * - warnings: the job can be activated anyway,
 * - errors: the job cannot be activated, only the precheck can be opened.
 *
 * The icon carries the job and the URLs in data attributes. The server checks
 * the precheck again when the job is activated (index.php), so changes made in
 * the meantime are taken into account. Without JavaScript, the icon opens the
 * confirmation page of index.php instead.
 *
 * The click is handled on the document, so icons that are added later, e.g.
 * when the report is reloaded after filtering or sorting, work as well.
 *
 * @module     tool_capscheduler/activate_job
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import {getStrings} from 'core/str';

/** @var {boolean} initialised Whether the click handler is already registered. */
let initialised = false;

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
 * Load the strings of the dialogue.
 *
 * @param {string} jobname Name of the job, for the title.
 * @returns {Promise<string[]>} The strings, in the order of the list below.
 */
const loadStrings = (jobname) => getStrings([
    {key: 'precheck_activate_title', component: 'tool_capscheduler', param: jobname},
    {key: 'precheck_activate_ok', component: 'tool_capscheduler'},
    {key: 'precheck_activate_warnings', component: 'tool_capscheduler'},
    {key: 'precheck_activate_errors', component: 'tool_capscheduler'},
    {key: 'precheck_filter_error', component: 'tool_capscheduler'},
    {key: 'precheck_filter_warning', component: 'tool_capscheduler'},
    {key: 'precheck_filter_unchanged', component: 'tool_capscheduler'},
    {key: 'precheck_filter_ok', component: 'tool_capscheduler'},
    {key: 'precheck_show', component: 'tool_capscheduler'},
    {key: 'job_activate', component: 'tool_capscheduler'},
    {key: 'precheck_activate_anyway', component: 'tool_capscheduler'},
]);

/**
 * Run the precheck and show the activation dialogue for a job.
 *
 * @param {HTMLElement} link The activate icon that was clicked.
 */
const showDialogue = async(link) => {
    const [summary, strings] = await Promise.all([
        Ajax.call([{
            methodname: 'tool_capscheduler_precheck_summary',
            args: {jobid: parseInt(link.dataset.jobid, 10)},
        }])[0],
        loadStrings(link.dataset.jobname),
    ]);
    const [title, textok, textwarnings, texterrors, labelerror, labelwarning, labelunchanged, labelok,
        showprecheck, activate, activateanyway] = strings;

    const haserrors = summary.errors > 0 || summary.joberrors.length > 0;
    const haswarnings = summary.warnings > 0;

    // Body: summary text, errors of the job as a whole, numbers per status and a link to the precheck.
    let text = textok;
    if (haserrors) {
        text = texterrors;
    } else if (haswarnings) {
        text = textwarnings;
    }
    let body = '<p>' + text + '</p>';
    if (summary.joberrors.length) {
        body += '<ul>' + summary.joberrors.map((error) => '<li>' + escapeHtml(error) + '</li>').join('') + '</ul>';
    }
    const counts = [
        [labelerror, summary.errors],
        [labelwarning, summary.warnings],
        [labelunchanged, summary.unchanged],
        [labelok, summary.ok],
    ];
    body += '<ul>' + counts.map(([label, count]) => '<li>' + label + ': ' + count + '</li>').join('') + '</ul>';
    body += '<a href="' + escapeHtml(link.dataset.precheckUrl) + '">' + showprecheck + '</a>';

    // With errors the job cannot be activated: only show the result.
    if (haserrors) {
        await Modal.create({title: title, body: body, show: true, removeOnClose: true});
        return;
    }

    const modal = await ModalSaveCancel.create({
        title: title,
        body: body,
        buttons: {save: haswarnings ? activateanyway : activate},
        show: true,
        removeOnClose: true,
    });
    modal.getRoot().on(ModalEvents.save, () => {
        window.location.href = haswarnings ? link.dataset.forceUrl : link.dataset.activateUrl;
    });
};

/**
 * Register the click handler for the activate icons.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-action="tool_capscheduler-activate"]');
        if (!link) {
            return;
        }
        event.preventDefault();
        showDialogue(link).catch(Notification.exception);
    });
};
