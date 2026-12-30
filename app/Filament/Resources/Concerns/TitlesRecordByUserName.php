<?php

namespace App\Filament\Resources\Concerns;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

trait TitlesRecordByUserName
{
    /**
     * Page headings and breadcrumbs ("View ...", "Edit ...") show the person's name.
     */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return filled($record?->user?->name)
            ? $record->user->name
            : parent::getRecordTitle($record);
    }
}
