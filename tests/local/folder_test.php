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

/**
 * Unit tests for the folder persistent.
 *
 * The tests follow the order of the methods in the class folder.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(folder::class)]
final class folder_test extends \advanced_testcase {
    /**
     * Reset the database after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create and save a folder.
     *
     * @param string $name Name of the folder.
     * @param array $data Further properties of the folder.
     * @return folder The saved folder.
     */
    private function create_folder(string $name, array $data = []): folder {
        $folder = new folder(0, (object) array_merge(['name' => $name], $data));
        $folder->create();
        return $folder;
    }

    /**
     * Create and save a job in a folder.
     *
     * @param int|null $folderid ID of the folder, null for none.
     * @return job The saved job.
     */
    private function create_job(?int $folderid): job {
        $job = new job(0, (object) [
            'name' => 'Job',
            'targetlevel' => CONTEXT_COURSECAT,
            'folderid' => $folderid,
        ]);
        $job->create();
        return $job;
    }

    /**
     * A new folder gets the expected default values.
     */
    public function test_define_properties_defaults(): void {
        $folder = $this->create_folder('Folder');

        $this->assertSame('', $folder->get('description'));
        $this->assertEquals(FORMAT_HTML, $folder->get('descriptionformat'));
        $this->assertNull($folder->get('parentid'));
    }

    /**
     * The name must not be empty and not longer than 255 characters.
     */
    public function test_validate_name(): void {
        $folder = new folder(0, (object) ['name' => '']);
        $this->assertFalse($folder->is_valid());
        $this->assertArrayHasKey('name', $folder->get_errors());

        $folder = new folder(0, (object) ['name' => '   ']);
        $this->assertFalse($folder->is_valid());
        $this->assertArrayHasKey('name', $folder->get_errors());

        $folder = new folder(0, (object) ['name' => str_repeat('a', 256)]);
        $this->assertFalse($folder->is_valid());
        $this->assertArrayHasKey('name', $folder->get_errors());

        $folder = new folder(0, (object) ['name' => str_repeat('a', 255)]);
        $this->assertTrue($folder->is_valid());
    }

    /**
     * Only folders on the first level (parentid 0) are allowed.
     */
    public function test_validate_parentid(): void {
        $parent = $this->create_folder('Parent');

        $folder = new folder(0, (object) ['name' => 'Child', 'parentid' => $parent->get('id')]);
        $this->assertFalse($folder->is_valid());
        $this->assertArrayHasKey('parentid', $folder->get_errors());

        $folder = new folder(0, (object) ['name' => 'Top', 'parentid' => 0]);
        $this->assertTrue($folder->is_valid());
    }

    /**
     * New folders are added at the end, a given sort order is kept.
     */
    public function test_before_create(): void {
        $first = $this->create_folder('First');
        $second = $this->create_folder('Second');
        $this->assertEquals(1, $first->get('sortorder'));
        $this->assertEquals(2, $second->get('sortorder'));

        $given = $this->create_folder('Given', ['sortorder' => 10]);
        $this->assertEquals(10, $given->get('sortorder'));

        $next = $this->create_folder('Next');
        $this->assertEquals(11, $next->get('sortorder'));
    }

    /**
     * Deleting a folder moves its jobs out of it, other folders are not touched.
     */
    public function test_before_delete(): void {
        $folder = $this->create_folder('Folder');
        $other = $this->create_folder('Other');
        $job1 = $this->create_job($folder->get('id'));
        $job2 = $this->create_job($folder->get('id'));
        $job3 = $this->create_job($other->get('id'));

        $folder->delete();

        $this->assertFalse(folder::record_exists($job1->get('folderid')));
        $this->assertNull((new job($job1->get('id')))->get('folderid'));
        $this->assertNull((new job($job2->get('id')))->get('folderid'));
        $this->assertEquals($other->get('id'), (new job($job3->get('id')))->get('folderid'));
    }

    /**
     * Only the jobs of the folder are counted, archived jobs included.
     */
    public function test_count_jobs(): void {
        $folder = $this->create_folder('Folder');
        $other = $this->create_folder('Other');
        $this->assertSame(0, $folder->count_jobs());

        $this->create_job($folder->get('id'));
        $archived = $this->create_job($folder->get('id'));
        $archived->set('archived', 1);
        $archived->update();
        $this->create_job($other->get('id'));
        $this->create_job(null);

        $this->assertSame(1, $folder->count_jobs());
        $this->assertSame(2, $folder->count_jobs(true));
        $this->assertSame(1, $other->count_jobs());
    }

    /**
     * Several folders are deleted at once, their jobs are kept, unknown IDs are ignored.
     */
    public function test_delete_multiple(): void {
        $folder1 = $this->create_folder('One');
        $folder2 = $this->create_folder('Two');
        $keep = $this->create_folder('Keep');
        $job1 = $this->create_job($folder1->get('id'));
        $job2 = $this->create_job($folder2->get('id'));
        $job3 = $this->create_job($keep->get('id'));

        $count = folder::delete_multiple([$folder1->get('id'), $folder2->get('id'), $folder2->get('id'), 999999]);

        $this->assertSame(2, $count);
        $this->assertFalse(folder::record_exists($folder1->get('id')));
        $this->assertFalse(folder::record_exists($folder2->get('id')));
        $this->assertTrue(folder::record_exists($keep->get('id')));
        $this->assertNull((new job($job1->get('id')))->get('folderid'));
        $this->assertNull((new job($job2->get('id')))->get('folderid'));
        $this->assertEquals($keep->get('id'), (new job($job3->get('id')))->get('folderid'));
    }

    /**
     * The options are keyed by ID and ordered by sort order and name.
     */
    public function test_get_options(): void {
        $this->assertSame([], folder::get_options());

        $b = $this->create_folder('B', ['sortorder' => 5]);
        $a = $this->create_folder('A', ['sortorder' => 5]);
        $c = $this->create_folder('C', ['sortorder' => 1]);

        $options = folder::get_options();
        $this->assertSame([$c->get('id'), $a->get('id'), $b->get('id')], array_keys($options));
        $this->assertSame('A', $options[$a->get('id')]);
    }
}
