<?php

namespace App\Support;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Schema;

/**
 * How every date input of the project looks: day / month / year, with the
 * pattern written beside its label. Only the display changes - the value that
 * is saved stays Y-m-d. The browser's own date input is not used, because it
 * orders the date by the browser's language and cannot be told otherwise.
 */
class DateInput
{
    public const DISPLAY_FORMAT = 'd/m/Y';

    public const PATTERN_LABEL = '(DMY)';

    /**
     * Applies to every DatePicker and DateTimePicker, present and future.
     */
    public static function configure(): void
    {
        DateTimePicker::configureUsing(function (DateTimePicker $picker): void {
            if ($picker instanceof TimePicker) {
                return;
            }

            $picker
                ->native(false)
                ->defaultDateDisplayFormat(self::DISPLAY_FORMAT)
                ->defaultDateTimeDisplayFormat(self::DISPLAY_FORMAT.' H:i')
                ->defaultDateTimeWithSecondsDisplayFormat(self::DISPLAY_FORMAT.' H:i:s')
                ->weekStartsOnSunday()
                ->closeOnDateSelection(fn (DateTimePicker $component): bool => ! $component->hasTime())
                ->afterLabel(fn (DateTimePicker $component): ?Schema => $component->isLabelHidden()
                    ? null
                    : Schema::start([self::PATTERN_LABEL]));
        });
    }
}
