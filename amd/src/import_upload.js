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
 * Enable the button "Continue" of the upload form of the import only when a file is chosen.
 *
 * The file picker of Moodle shows the chosen file as link in its area
 * ".filepicker-filename", also after drag and drop. The module watches the
 * form for changes and enables the button while such a link exists. Without
 * JavaScript the button stays enabled, and the required rule of the form
 * reports a missing file.
 *
 * @module     tool_capscheduler/import_upload
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Watch the file picker of the form.
 *
 * @param {string} formId ID of the form.
 */
export const init = (formId) => {
    const form = document.getElementById(formId);
    const button = form ? form.querySelector('[name="submitbutton"]') : null;
    if (!button) {
        return;
    }

    /**
     * Enable the button while a file is chosen.
     */
    const update = () => {
        button.disabled = !form.querySelector('.filepicker-filename a');
    };

    new MutationObserver(update).observe(form, {childList: true, subtree: true});
    update();
};
