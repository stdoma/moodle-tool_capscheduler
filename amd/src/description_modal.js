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
 * Show the full description of a job or folder in a modal.
 *
 * The info icons (page_helper::description_icon()) carry the title in
 * data-description-title and the formatted description in data-description.
 * Hovering shows a shortened tooltip; clicking opens this modal with the full
 * text.
 *
 * The click is handled on the document, so icons that are added later, e.g.
 * when the report is reloaded after filtering or sorting, work as well.
 *
 * @module     tool_capscheduler/description_modal
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import Notification from 'core/notification';

/** @var {boolean} initialised Whether the click handler is already registered. */
let initialised = false;

/**
 * Register the click handler for the info icons.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;

    document.addEventListener('click', (event) => {
        const button = event.target.closest('.tool-capscheduler-description');
        if (!button) {
            return;
        }
        event.preventDefault();

        Modal.create({
            title: button.dataset.descriptionTitle,
            body: button.dataset.description,
            show: true,
            removeOnClose: true,
        }).catch(Notification.exception);
    });
};
