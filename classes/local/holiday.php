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
use stdClass;

/**
 * Holiday or other day without pre-warnings.
 *
 * Pre-warnings are not sent on weekends and on holidays that are marked as
 * considered ({@see prewarning::get_warntime()}). Holidays are imported
 * from an iCalendar file (.ics), e.g. from a public holiday calendar, or
 * added by hand. Every day exists once; days in the past are deleted by
 * the scheduled task.
 *
 * Days are stored as integer YYYYMMDD in the timezone of the server, so they
 * do not depend on the time of day or on daylight saving time.
 *
 * @package    tool_capscheduler
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class holiday extends persistent {
    /** @var string Database table of the holidays. */
    const TABLE = 'tool_capscheduler_holiday';

    /** @var int Maximum number of days taken from one entry of a calendar file that spans several days. */
    const MAX_DAYS = 31;

    // ----------------------------------------------------------------------------------------------------------------
    // Definition and validation of the properties.

    /**
     * Define the properties of a holiday.
     *
     * @return array Property definitions for the persistent.
     */
    protected static function define_properties() {
        return [
            'day' => [
                'type' => PARAM_INT,
            ],
            'name' => [
                'type' => PARAM_TEXT,
                'default' => '',
            ],
            'enabled' => [
                'type' => PARAM_BOOL,
                'default' => 1,
            ],
        ];
    }

    /**
     * Validate the day: a valid date as YYYYMMDD.
     *
     * @param int $value The day.
     * @return true|\lang_string True if valid, otherwise the error.
     */
    protected function validate_day($value) {
        $value = (int) $value;
        if (!checkdate(intdiv($value, 100) % 100, $value % 100, intdiv($value, 10000))) {
            return new \lang_string('error_holidayday', 'tool_capscheduler');
        }
        return true;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Days.

    /**
     * Get the day of a time, in the timezone of the server.
     *
     * @param int $time Unix timestamp.
     * @return int Day as YYYYMMDD.
     */
    public static function day_of(int $time): int {
        $date = (new \DateTimeImmutable('@' . $time))->setTimezone(\core_date::get_server_timezone_object());
        return (int) $date->format('Ymd');
    }

    /**
     * Get the start of a day, in the timezone of the server.
     *
     * @param int $day Day as YYYYMMDD.
     * @return int Unix timestamp of midnight.
     */
    public static function to_time(int $day): int {
        $date = \DateTimeImmutable::createFromFormat('!Ymd', (string) $day, \core_date::get_server_timezone_object());
        return $date->getTimestamp();
    }

    /**
     * Check whether a day is a Saturday or Sunday. Holidays on these days do not count anyway.
     *
     * @param int $day Day as YYYYMMDD.
     * @return bool True if the day is on a weekend.
     */
    public static function is_weekend(int $day): bool {
        // The weekday of a date does not depend on a timezone.
        return (int) \DateTimeImmutable::createFromFormat('!Ymd', (string) $day)->format('N') >= 6;
    }

    /**
     * Check whether a time is on a holiday that is considered.
     *
     * @param int $time Unix timestamp.
     * @return bool True if the day is a considered holiday.
     */
    public static function is_holiday(int $time): bool {
        return self::record_exists_select('day = ? AND enabled = 1', [self::day_of($time)]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Import.

    /**
     * Read the days from an iCalendar file.
     *
     * Every event (VEVENT) gives one day, or several days if it lasts longer
     * (DTEND is the day after the last day, as usual in iCalendar), at most
     * {@see self::MAX_DAYS}. The name is the summary of the event. Repeating
     * events (RRULE) are only taken for their first day. If several events
     * fall on the same day, their names are joined.
     *
     * @param string $content Content of the file.
     * @return stdClass Days (days: name keyed by YYYYMMDD, sorted) and notes about entries not taken completely (warnings).
     * @throws \moodle_exception If the file is no iCalendar file or contains no events.
     */
    public static function parse_ical(string $content): stdClass {
        global $CFG;
        require_once($CFG->libdir . '/bennu/bennu.inc.php');

        if (strpos($content, 'BEGIN:VCALENDAR') === false) {
            throw new \moodle_exception('error_holidayfile', 'tool_capscheduler');
        }
        $ical = new \iCalendar();
        $ical->unserialize($content);
        if (empty($ical->components['VEVENT'])) {
            throw new \moodle_exception('error_holidayfile', 'tool_capscheduler');
        }

        $days = [];
        $warnings = [];
        foreach ($ical->components['VEVENT'] as $event) {
            $name = trim((string) ($event->properties['SUMMARY'][0]->value ?? ''));
            $start = self::parse_ical_day((string) ($event->properties['DTSTART'][0]->value ?? ''));
            if ($start === null) {
                $warnings[] = get_string('holiday_import_nodate', 'tool_capscheduler', s($name));
                continue;
            }
            $end = self::parse_ical_day((string) ($event->properties['DTEND'][0]->value ?? ''));

            // DTEND is exclusive: an event of one day ends on the next day.
            $time = self::to_time($start);
            $endtime = $end !== null && $end > $start ? self::to_time($end) : $time + DAYSECS;
            $count = 0;
            while ($time < $endtime && $count < self::MAX_DAYS) {
                $day = self::day_of($time);
                $days[$day] = isset($days[$day]) && $days[$day] !== $name ? $days[$day] . ' / ' . $name : $name;
                $time = (new \DateTimeImmutable('@' . $time))->setTimezone(\core_date::get_server_timezone_object())
                    ->modify('+1 day')->getTimestamp();
                $count++;
            }
            if ($time < $endtime) {
                $warnings[] = get_string('holiday_import_toolong', 'tool_capscheduler', (object) [
                    'name' => s($name),
                    'max' => self::MAX_DAYS,
                ]);
            }
            if (!empty($event->properties['RRULE'])) {
                $warnings[] = get_string('holiday_import_repeating', 'tool_capscheduler', s($name));
            }
        }
        ksort($days);
        return (object) ['days' => $days, 'warnings' => $warnings];
    }

    /**
     * Add days that do not exist yet. Existing days keep their name and whether they are considered.
     *
     * @param string[] $days Names keyed by day (YYYYMMDD).
     * @param bool[] $enabled Whether a new day is considered, keyed by day; days not listed are considered.
     * @return int Number of days added.
     */
    public static function add_days(array $days, array $enabled = []): int {
        global $DB;

        $existing = array_flip($DB->get_fieldset_select(self::TABLE, 'day', '1 = 1'));
        $added = 0;
        foreach ($days as $day => $name) {
            if (isset($existing[$day])) {
                continue;
            }
            $holiday = new self(0, (object) [
                'day' => (int) $day,
                'name' => \core_text::substr(clean_param((string) $name, PARAM_TEXT), 0, 255),
                'enabled' => (int) ($enabled[$day] ?? 1),
            ]);
            $holiday->create();
            $added++;
        }
        return $added;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Changing several days.

    /**
     * Set several days to considered or ignored at once, e.g. selected in the list of holidays.
     *
     * @param int[] $ids IDs of the days; IDs that do not exist are ignored.
     * @param bool $enabled True to consider the days, false to ignore them.
     * @return int Number of days changed; days that have the setting already are not counted.
     */
    public static function set_enabled_multiple(array $ids, bool $enabled): int {
        $count = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $holiday = self::get_record(['id' => $id]);
            if ($holiday && (bool) $holiday->get('enabled') !== $enabled) {
                $holiday->set('enabled', (int) $enabled);
                $holiday->update();
                $count++;
            }
        }
        return $count;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Deletion and clean-up.

    /**
     * Delete several days at once, e.g. selected in the list of holidays.
     *
     * @param int[] $ids IDs of the days; IDs that do not exist are ignored.
     * @return int Number of days deleted.
     */
    public static function delete_multiple(array $ids): int {
        $count = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $holiday = self::get_record(['id' => $id]);
            if ($holiday) {
                $holiday->delete();
                $count++;
            }
        }
        return $count;
    }

    /**
     * Delete the days in the past. Called by the scheduled task.
     *
     * @param int $now The current time.
     * @return int Number of days deleted.
     */
    public static function delete_past(int $now): int {
        global $DB;

        $select = 'day < ?';
        $params = [self::day_of($now)];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $select, $params);
        }
        return $count;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Helpers.

    /**
     * Get the day of a DTSTART or DTEND value of an iCalendar file.
     *
     * Only the date is used: holidays are whole days. Values with a time in
     * UTC (ending with Z) are converted to the timezone of the server first.
     *
     * @param string $value Value, e.g. 20270101 or 20270101T000000Z.
     * @return int|null Day as YYYYMMDD, or null if the value is no date.
     */
    private static function parse_ical_day(string $value): ?int {
        if (preg_match('/^(\d{8})T(\d{6})Z$/', $value, $matches)) {
            $time = \DateTimeImmutable::createFromFormat('YmdHis', $matches[1] . $matches[2], new \DateTimeZone('UTC'));
            return $time ? self::day_of($time->getTimestamp()) : null;
        }
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $matches)) {
            return null;
        }
        if (!checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }
        return (int) ($matches[1] . $matches[2] . $matches[3]);
    }
}
