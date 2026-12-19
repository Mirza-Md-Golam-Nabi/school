<?php

namespace App\Filament\Resources\Concerns;

use App\Models\AdmitCard;
use App\Models\Marksheet;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;

/**
 * The "Generated" column of the marksheet and admit card lists: ready, being
 * built, failed, or not generated.
 */
class PdfGeneratedColumn
{
    public static function make(): IconColumn
    {
        return IconColumn::make('is_generated')
            ->label('Generated')
            ->boolean()
            ->icon(fn (Marksheet|AdmitCard $record): ?Heroicon => match (true) {
                $record->isGenerating() => Heroicon::OutlinedClock,
                $record->hasGenerationFailed() => Heroicon::OutlinedExclamationTriangle,
                default => null,
            })
            ->color(fn (Marksheet|AdmitCard $record): ?string => $record->isGenerating() ? 'warning' : null)
            ->tooltip(fn (Marksheet|AdmitCard $record): string => match (true) {
                $record->is_generated => 'তৈরি আছে',
                $record->isGenerating() => 'তৈরি হচ্ছে…',
                $record->hasGenerationFailed() => 'তৈরি করা যায়নি',
                default => 'তৈরি নেই',
            })
            ->alignCenter();
    }
}
