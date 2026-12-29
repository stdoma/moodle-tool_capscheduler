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
 * Page "Upcoming runs": choice of the period and the jobs, and the results of the precheck.
 *
 * The page contains all run times of 90 days for all jobs. The buttons above
 * the table are links that load the page with the choice; here they show or
 * hide the rows instead, without loading the page again:
 * - period: run times later than now plus the chosen number of days are hidden,
 * - jobs: all, only active or only inactive jobs.
 * Headings of days without visible run times are hidden, the stripes are set
 * again for the visible rows, and the address of the page is updated, so
 * reloading keeps the choice.
 *
 * Afterwards the results of the precheck are loaded for every job of the
 * table, all in one request (web service tool_capscheduler_precheck_summary).
 * The link "Show precheck" of every row of a job is replaced by a badge with
 * the result, which still links to the precheck.
 *
 * @module     tool_capscheduler/upcoming
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getString} from 'core/str';

/** Seconds of a day. */
const DAYSECS = 86400;

/**
 * Show or hide the rows of the table for the chosen period and jobs.
 *
 * @param {HTMLTableElement} table The table.
 * @param {HTMLElement} none The note shown when no run time matches.
 * @param {number} now Current time when the page was loaded (Unix timestamp).
 * @param {number} days Chosen period in days.
 * @param {string} show Chosen jobs: all, active or inactive.
 */
const apply = (table, none, now, days, show) => {
    const until = now + days * DAYSECS;
    const shown = new Set();
    let stripe = false;
    let day = null;

    table.querySelectorAll('tbody tr').forEach((row) => {
        if (row.dataset.group) {
            day = row.dataset.day;
            stripe = false;
            return;
        }
        const active = row.dataset.active === '1';
        const visible = parseInt(row.dataset.time, 10) <= until && (show === 'all' || (show === 'active') === active);
        row.classList.toggle('d-none', !visible);
        row.classList.toggle('tool-capscheduler-stripe', visible && stripe);
        if (visible) {
            stripe = !stripe;
            shown.add(day);
        }
    });
    table.querySelectorAll('tbody tr[data-group]').forEach((row) => {
        row.classList.toggle('d-none', !shown.has(row.dataset.day));
    });

    table.classList.toggle('d-none', shown.size === 0);
    none.classList.toggle('d-none', shown.size > 0);
};

/**
 * Replace the precheck links of the rows of a job by a badge with the result.
 *
 * @param {HTMLTableElement} table The table.
 * @param {string} jobid ID of the job.
 * @param {Object} result Result of the web service: errors, warnings, unchanged, ok, joberrors.
 */
const showPrecheck = async(table, jobid, result) => {
    const errors = result.errors + result.joberrors.length;
    let text;
    let classes;
    if (errors > 0) {
        text = await getString('upcoming_precheck_errors', 'tool_capscheduler', errors);
        classes = 'bg-danger';
    } else if (result.warnings > 0) {
        text = await getString('upcoming_precheck_warnings', 'tool_capscheduler', result.warnings);
        classes = 'bg-warning text-dark';
    } else {
        text = await getString('precheck_status_ok', 'tool_capscheduler');
        classes = 'bg-success';
    }
    table.querySelectorAll(`[data-precheck-jobid="${jobid}"]`).forEach((cell) => {
        const link = document.createElement('a');
        link.href = cell.dataset.url;
        link.className = `badge ${classes}`;
        link.textContent = text;
        cell.replaceChildren(link);
    });
};

/**
 * Load the results of the precheck for all jobs of the table, in one request.
 *
 * If the precheck of a job cannot be loaded, its rows keep the link to the precheck.
 *
 * @param {HTMLTableElement} table The table.
 */
const loadPrechecks = (table) => {
    const cells = table.querySelectorAll('[data-precheck-jobid]');
    const jobids = [...new Set(Array.from(cells, (cell) => cell.dataset.precheckJobid))];
    if (!jobids.length) {
        return;
    }
    const requests = Ajax.call(jobids.map((jobid) => ({
        methodname: 'tool_capscheduler_precheck_summary',
        args: {jobid: parseInt(jobid, 10)},
    })));
    requests.forEach((request, index) => {
        request.then((result) => showPrecheck(table, jobids[index], result)).catch(() => {
            // The link to the precheck stays.
        });
    });
};

/**
 * Set up the page.
 *
 * @param {string} tableId ID of the table of the run times.
 * @param {number} now Current time when the page was loaded (Unix timestamp).
 */
export const init = (tableId, now) => {
    const table = document.getElementById(tableId);
    const filters = document.querySelector('[data-region="filters"]');
    const none = document.querySelector('[data-region="none"]');
    if (!table || !filters || !none) {
        return;
    }
    let days = parseInt(filters.dataset.days, 10);
    let show = filters.dataset.show;

    filters.addEventListener('click', (event) => {
        const button = event.target.closest('a[data-filter]');
        if (!button) {
            return;
        }
        event.preventDefault();
        if (button.dataset.filter === 'days') {
            days = parseInt(button.dataset.value, 10);
        } else {
            show = button.dataset.value;
        }

        // Mark the chosen buttons and let all links point to the current choice, also for reloading.
        filters.querySelectorAll('a[data-filter]').forEach((link) => {
            const current = link.dataset.filter === 'days' ? String(days) : show;
            const chosen = link.dataset.value === current;
            link.classList.toggle('active', chosen);
            link.setAttribute('aria-current', chosen ? 'true' : 'false');
            const url = new URL(link.href);
            url.searchParams.set('days', link.dataset.filter === 'days' ? link.dataset.value : days);
            url.searchParams.set('show', link.dataset.filter === 'show' ? link.dataset.value : show);
            link.href = url.toString();
        });
        const url = new URL(window.location.href);
        url.searchParams.set('days', days);
        url.searchParams.set('show', show);
        window.history.replaceState(null, '', url.toString());

        apply(table, none, now, days, show);
    });

    loadPrechecks(table);
};
