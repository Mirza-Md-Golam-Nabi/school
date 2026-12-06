<?php

namespace Database\Seeders\Helpers;

use App\Models\SchoolSetting;
use App\Support\SchoolSettingStore;
use Illuminate\Support\Carbon;

class AttendanceSeedHelper
{
    /**
     * The last $months months up to yesterday - from January 1 early in the
     * year, so the range never reaches back into last year.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function dateRange(int $months = 2): array
    {
        $today = Carbon::today();

        $from = $today->month <= $months
            ? $today->copy()->startOfYear()
            : $today->copy()->subMonths($months);

        return [$from, $today->copy()->subDay()];
    }

    public static function ensureWeekendDaysConfigured(): void
    {
        if (SchoolSetting::get('weekend_days') === null) {
            SchoolSetting::set('weekend_days', json_encode(['friday', 'saturday']));

            // SchoolSetting's `saved` event clears the settings cache, but DatabaseSeeder's
            // WithoutModelEvents switches it off - without this, the cached (empty) settings
            // would make WorkingDaysCalculator fall back to Friday only.
            app(SchoolSettingStore::class)->forget();
        }
    }
}
