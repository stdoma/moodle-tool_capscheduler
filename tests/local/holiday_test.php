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
 * Unit tests for the holidays.
 *
 * The tests follow the order of the methods in the class holiday, followed
 * by the scheduled task that deletes past days. All dates are in the
 * timezone Europe/Berlin.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(holiday::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_capscheduler\task\daily_cleanup::class)]
final class holiday_test extends \advanced_testcase {
    /**
     * Reset the database after each test, as admin, with the timezone of the server Europe/Berlin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/Berlin');
    }

    /**
     * Get a time in Europe/Berlin.
     *
     * @param string $date Date and time, e.g. 2027-01-01 10:00.
     * @return int Unix timestamp.
     */
    private function time(string $date): int {
        return (new \DateTimeImmutable($date, new \DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    /**
     * Build an iCalendar file from events.
     *
     * @param string[] $events Lines of the events, without BEGIN and END.
     * @return string Content of the file.
     */
    private function ical(array $events): string {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//EN'];
        foreach ($events as $event) {
            $lines = array_merge($lines, ['BEGIN:VEVENT'], explode("\n", $event), ['END:VEVENT']);
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * A day must be a valid date.
     */
    public function test_validate_day(): void {
        $this->assertTrue((new holiday(0, (object) ['day' => 20270101, 'name' => 'New year']))->is_valid());
        $this->assertFalse((new holiday(0, (object) ['day' => 20270230, 'name' => 'Invalid']))->is_valid());
    }

    /**
     * day_of() and to_time() convert between times and days in the timezone of the server.
     */
    public function test_day_of_and_to_time(): void {
        $this->assertSame(20270101, holiday::day_of($this->time('2027-01-01 00:00')));
        $this->assertSame(20261231, holiday::day_of($this->time('2026-12-31 23:59')));
        $this->assertSame($this->time('2027-07-01 00:00'), holiday::to_time(20270701));
    }

    /**
     * Saturdays and Sundays are weekend days.
     */
    public function test_is_weekend(): void {
        $this->assertFalse(holiday::is_weekend(20270108));
        $this->assertTrue(holiday::is_weekend(20270109));
        $this->assertTrue(holiday::is_weekend(20270110));
        $this->assertFalse(holiday::is_weekend(20270111));
    }

    /**
     * Only considered days count as holiday, at any time of the day.
     */
    public function test_is_holiday(): void {
        holiday::add_days([20270101 => 'New year', 20270102 => 'Ignored'], [20270102 => 0]);

        $this->assertTrue(holiday::is_holiday($this->time('2027-01-01 23:30')));
        $this->assertFalse(holiday::is_holiday($this->time('2027-01-02 10:00')));
        $this->assertFalse(holiday::is_holiday($this->time('2027-01-03 10:00')));
    }

    /**
     * Single days, days over several days (end exclusive), several events on one day and times in UTC are read.
     */
    public function test_parse_ical(): void {
        $parsed = holiday::parse_ical($this->ical([
            "DTSTART;VALUE=DATE:20270101\nDTEND;VALUE=DATE:20270102\nSUMMARY:New year",
            "DTSTART;VALUE=DATE:20271227\nDTEND;VALUE=DATE:20271230\nSUMMARY:Closed",
            "DTSTART;VALUE=DATE:20271228\nSUMMARY:Staff day",
            "DTSTART:20270502T220000Z\nSUMMARY:Utc",
        ]));

        $this->assertSame([
            20270101 => 'New year',
            20270503 => 'Utc',
            20271227 => 'Closed',
            20271228 => 'Closed / Staff day',
            20271229 => 'Closed',
        ], $parsed->days);
        $this->assertSame([], $parsed->warnings);
    }

    /**
     * Too long and repeating events are taken partly, with a note; events without a date are skipped.
     */
    public function test_parse_ical_warnings(): void {
        $parsed = holiday::parse_ical($this->ical([
            "DTSTART;VALUE=DATE:20270701\nDTEND;VALUE=DATE:20270901\nSUMMARY:Summer",
            "DTSTART;VALUE=DATE:20270101\nRRULE:FREQ=YEARLY\nSUMMARY:New year",
            "SUMMARY:No date",
        ]));

        $this->assertCount(holiday::MAX_DAYS + 1, $parsed->days);
        $this->assertCount(3, $parsed->warnings);
    }

    /**
     * A file that is no iCalendar file is rejected.
     */
    public function test_parse_ical_invalid(): void {
        $this->expectException(\moodle_exception::class);
        holiday::parse_ical('day;name');
    }

    /**
     * New days are added; existing days keep their name and whether they are considered.
     */
    public function test_add_days(): void {
        holiday::add_days([20270101 => 'New year'], [20270101 => 0]);

        $added = holiday::add_days([20270101 => 'Other name', 20270102 => 'Second'], [20270102 => 1]);

        $this->assertSame(1, $added);
        $existing = holiday::get_record(['day' => 20270101]);
        $this->assertSame('New year', $existing->get('name'));
        $this->assertFalse((bool) $existing->get('enabled'));
        $this->assertTrue((bool) holiday::get_record(['day' => 20270102])->get('enabled'));
    }

    /**
     * Several days are set to considered or ignored at once; only days that really change are counted.
     */
    public function test_set_enabled_multiple(): void {
        holiday::add_days([20270101 => 'First', 20270102 => 'Second'], [20270102 => 0]);
        $ids = [holiday::get_record(['day' => 20270101])->get('id'), holiday::get_record(['day' => 20270102])->get('id')];

        $this->assertSame(1, holiday::set_enabled_multiple($ids, false));
        $this->assertSame(0, holiday::count_records(['enabled' => 1]));

        $this->assertSame(2, holiday::set_enabled_multiple(array_merge($ids, [999999]), true));
        $this->assertSame(2, holiday::count_records(['enabled' => 1]));
    }

    /**
     * Several days are deleted at once; IDs that do not exist are ignored.
     */
    public function test_delete_multiple(): void {
        holiday::add_days([20270101 => 'First', 20270102 => 'Second', 20270103 => 'Third']);
        $first = holiday::get_record(['day' => 20270101]);
        $second = holiday::get_record(['day' => 20270102]);

        $this->assertSame(2, holiday::delete_multiple([$first->get('id'), $second->get('id'), $second->get('id'), 999999]));
        $this->assertSame(1, holiday::count_records());
    }

    /**
     * Days before today are deleted, today stays.
     */
    public function test_delete_past(): void {
        holiday::add_days([20270101 => 'Past', 20270102 => 'Today', 20270103 => 'Future']);

        $this->assertSame(1, holiday::delete_past($this->time('2027-01-02 12:00')));
        $this->assertFalse(holiday::record_exists_select('day = ?', [20270101]));
        $this->assertSame(2, holiday::count_records());
    }

    /**
     * The nightly clean-up deletes the days in the past.
     */
    public function test_task_deletes_past(): void {
        holiday::add_days([20200101 => 'Long ago']);

        $this->expectOutputRegex('/1 past holiday/');
        (new \tool_capscheduler\task\daily_cleanup())->execute();

        $this->assertSame(0, holiday::count_records());
    }
}
