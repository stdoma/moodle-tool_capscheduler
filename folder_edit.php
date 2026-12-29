<?php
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
 * Create or edit a folder.
 *
 * Without an id a new folder is created. After saving or cancelling, the
 * page returns to the folder list.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_capscheduler\form\folder_form;
use tool_capscheduler\local\access;
use tool_capscheduler\local\folder;
use tool_capscheduler\local\page_helper;

$id = optional_param('id', 0, PARAM_INT);

$url = new moodle_url('/admin/tool/capscheduler/folder_edit.php', ['id' => $id]);
admin_externalpage_setup('tool_capscheduler_jobs', '', null, $url);
// Editing folders is only for site administrators, see access.
access::require_manage();

$returnurl = new moodle_url('/admin/tool/capscheduler/folders.php');
$folder = new folder($id);
$form = new folder_form($url->out(false), ['persistent' => $folder]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}

if ($data = $form->get_data()) {
    if (empty($data->id)) {
        $folder = new folder(0, $data);
        $folder->create();
    } else {
        $folder->from_record($data);
        $folder->update();
    }
    redirect(
        $returnurl,
        get_string('folder_saved', 'tool_capscheduler'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$title = get_string($id ? 'folder_edit' : 'folder_add', 'tool_capscheduler');
$PAGE->set_title($title);

echo $OUTPUT->header();
echo page_helper::noscript_sticky_footer();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
