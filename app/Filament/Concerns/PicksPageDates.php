<?php

namespace App\Filament\Concerns;

use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

/**
 * Date inputs for pages that keep the picked date in a plain public property
 * ($date, or $fromDate and $toDate) instead of a form.
 */
trait PicksPageDates
{
    public function pageDatePicker(string $property, string $label, bool $isLive = false, bool $isLabelHidden = false): Schema
    {
        return Schema::make($this)->components([
            DatePicker::make($property)
                ->label($label)
                ->hiddenLabel($isLabelHidden)
                ->live(condition: $isLive),
        ]);
    }

    /**
     * The calendar sends "2026-12-31 00:00:00", or null when cleared, while the
     * pages work with "2026-12-31". Runs before the page's own updatedDate().
     */
    public function updatedPicksPageDates(string $property, mixed $value): void
    {
        if (! in_array($property, ['date', 'fromDate', 'toDate'], true)) {
            return;
        }

        // A day to mark is always needed; an open-ended range is allowed.
        $whenCleared = $property === 'date' ? now()->toDateString() : '';

        $this->{$property} = filled($value) ? Carbon::parse($value)->toDateString() : $whenCleared;
    }
}
