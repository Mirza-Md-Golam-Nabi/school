<?php

namespace App\Filament\Concerns;

/**
 * Links between the student attendance pages. The teacher panel's pages extend
 * the admin ones and only say which panel they belong to.
 */
trait LinksAttendancePages
{
    protected static function attendancePanelId(): string
    {
        return 'admin';
    }

    /**
     * Link to another attendance page of the panel this page belongs to.
     *
     * @param  array<string, int|string>  $parameters
     */
    public static function attendancePageUrl(string $page, array $parameters = []): string
    {
        return route('filament.'.static::attendancePanelId().".pages.{$page}", $parameters);
    }
}
