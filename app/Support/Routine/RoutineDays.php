<?php

namespace App\Support\Routine;

use App\Enums\WeekDay;
use App\Models\SchoolSetting;

/**
 * The days of a class routine, in the Bangladeshi school week order
 * (Saturday first).
 */
class RoutineDays
{
    /**
     * @var list<WeekDay>
     */
    public const WEEK_ORDER = [
        WeekDay::Saturday,
        WeekDay::Sunday,
        WeekDay::Monday,
        WeekDay::Tuesday,
        WeekDay::Wednesday,
        WeekDay::Thursday,
        WeekDay::Friday,
    ];

    /**
     * The given days (enum cases or their values) in week order, unknown values dropped.
     *
     * @param  array<int, WeekDay|string>  $days
     * @return list<WeekDay>
     */
    public static function ordered(array $days): array
    {
        $values = array_map(fn (WeekDay|string $day): string => $day instanceof WeekDay ? $day->value : $day, $days);

        return array_values(array_filter(
            self::WEEK_ORDER,
            fn (WeekDay $day): bool => in_array($day->value, $values, true),
        ));
    }

    /**
     * Every day that is not a weekend in Institute Settings → Session & Working Days.
     *
     * @return list<string>
     */
    public static function defaultWorkingDays(): array
    {
        $weekendDays = json_decode((string) SchoolSetting::get('weekend_days', '["friday"]'), true);
        $weekendDays = is_array($weekendDays) ? $weekendDays : ['friday'];

        return array_values(array_map(
            fn (WeekDay $day): string => $day->value,
            array_filter(self::WEEK_ORDER, fn (WeekDay $day): bool => ! in_array($day->value, $weekendDays, true)),
        ));
    }

    /**
     * Week-ordered options for a checkbox list.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::WEEK_ORDER)
            ->mapWithKeys(fn (WeekDay $day): array => [$day->value => __($day->getLabel())])
            ->all();
    }
}
