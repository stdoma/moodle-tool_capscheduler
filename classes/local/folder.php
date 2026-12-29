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

namespace tool_capscheduler\local;

use core\persistent;
use core_text;
use lang_string;
use tool_capscheduler\event;

/**
 * Folder to group jobs in the job list.
 *
 * Folders only have one level for now. The field parentid is already part of
 * the table, so a folder tree can be added later without changing the
 * database. Until then, parentid must stay empty.
 *
 * When a folder is deleted, its jobs are not deleted: they are moved out of
 * the folder and appear in the job list without a folder.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class folder extends persistent {
    /** @var string Database table of the folders. */
    const TABLE = 'tool_capscheduler_folder';

    /** @var int ID of the folder while it is deleted, for the event in after_delete(). */
    private $deletedid = 0;

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of a folder.
     *
     * @return array Property definitions for the persistent.
     */
    protected static function define_properties() {
        return [
            'name' => [
                'type' => PARAM_TEXT,
            ],
            'description' => [
                'type' => PARAM_RAW,
                'default' => '',
            ],
            'descriptionformat' => [
                'type' => PARAM_INT,
                'default' => FORMAT_HTML,
                'choices' => [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN],
            ],
            'parentid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'sortorder' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
        ];
    }

    /**
     * Validate the name: it must not be empty and not longer than 255 characters.
     *
     * @param string $value Name of the folder.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_name($value) {
        if (trim($value) === '' || core_text::strlen($value) > 255) {
            return new lang_string('error_nameempty', 'tool_capscheduler');
        }
        return true;
    }

    /**
     * Validate the parent folder: only one level is supported for now.
     *
     * @param int|null $value ID of the parent folder, null for none.
     * @return true|lang_string True if valid, otherwise the error message.
     */
    protected function validate_parentid($value) {
        if (!empty($value)) {
            return new lang_string('error_folderparent', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Hooks of persistent, in the order they are called when saving or deleting.

    /**
     * Put a new folder at the end of the list, unless a sort order is given.
     */
    protected function before_create() {
        global $DB;
        if (!$this->get('sortorder')) {
            $max = (int) $DB->get_field_sql('SELECT MAX(sortorder) FROM {' . self::TABLE . '}');
            $this->raw_set('sortorder', $max + 1);
        }
    }

    /**
     * Log the new folder.
     */
    protected function after_create() {
        event\folder_created::create_for_folder($this->get('id'))->trigger();
    }

    /**
     * Log the change of the folder.
     *
     * @param bool $result Whether the folder was updated.
     */
    protected function after_update($result) {
        if ($result) {
            event\folder_updated::create_for_folder($this->get('id'))->trigger();
        }
    }

    /**
     * Move the jobs of the folder out of it before the folder is deleted.
     *
     * This happens in before_delete(), because the persistent resets its id
     * before after_delete() is called. A folderid of null means "no folder".
     * For the same reason the ID is kept for the event in after_delete().
     */
    protected function before_delete() {
        global $DB;
        $DB->set_field(job::TABLE, 'folderid', null, ['folderid' => $this->get('id')]);
        $this->deletedid = (int) $this->get('id');
    }

    /**
     * Log the deletion of the folder.
     *
     * @param bool $result Whether the folder was deleted.
     */
    protected function after_delete($result) {
        if ($result && $this->deletedid) {
            event\folder_deleted::create_for_folder($this->deletedid)->trigger();
        }
        $this->deletedid = 0;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Information about the folder.

    /**
     * Count the jobs in this folder.
     *
     * By default only the jobs of the tab "Jobs" are counted, because the
     * folder list links the number to that tab. When a folder is deleted,
     * archived jobs are moved out of it as well, so they are counted there.
     *
     * @param bool $witharchived Whether to count archived jobs as well.
     * @return int Number of jobs.
     */
    public function count_jobs(bool $witharchived = false): int {
        $conditions = ['folderid' => $this->get('id')];
        if (!$witharchived) {
            $conditions['archived'] = 0;
        }
        return job::count_records($conditions);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Several folders.

    /**
     * Delete several folders at once, all or nothing.
     *
     * The jobs of the folders are kept and moved out of them (see
     * before_delete()). IDs of folders that do not exist (anymore) are
     * ignored, e.g. if a folder was deleted in another browser tab.
     *
     * @param int[] $folderids IDs of the folders to delete.
     * @return int Number of deleted folders.
     */
    public static function delete_multiple(array $folderids): int {
        global $DB;
        $count = 0;
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach (array_unique(array_map('intval', $folderids)) as $folderid) {
                if (!self::record_exists($folderid)) {
                    continue;
                }
                (new self($folderid))->delete();
                $count++;
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $count;
    }

    /**
     * Get all folders as options for a select element.
     *
     * @return array Folder names, keyed by folder ID, ordered by sort order and name.
     */
    public static function get_options(): array {
        $options = [];
        foreach (self::get_records_select('', [], 'sortorder ASC, name ASC') as $folder) {
            $options[$folder->get('id')] = format_string($folder->get('name'));
        }
        return $options;
    }
}
