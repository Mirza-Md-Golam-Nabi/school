<?php

namespace App\Filament\Resources\Concerns;

use Closure;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;

/**
 * The page-orientation picker of every PDF download / generate form, with
 * a small page that turns upright (Portrait) or sideways (Landscape) as the
 * choice changes. The field it follows must be live().
 */
class PageOrientationFields
{
    /**
     * The animated page; shows nothing while the field holds neither P nor L
     * (e.g. "each class's setting" or an empty class override).
     */
    public static function preview(string $field = 'orientation'): View
    {
        return View::make('filament.shared.orientation-preview')
            ->viewData(['orientationField' => $field]);
    }

    /**
     * The plain Portrait / Landscape radio, live so the preview follows it.
     */
    public static function radio(string $field = 'orientation', string|Closure $default = 'P'): Radio
    {
        return Radio::make($field)
            ->options([
                'P' => 'Portrait',
                'L' => 'Landscape',
            ])
            ->default($default)
            ->inline()
            ->inlineLabel(false)
            ->live()
            ->required();
    }

    /**
     * The "Orientation" section of the list PDF downloads: preview + radio.
     */
    public static function section(string $field = 'orientation', string $default = 'P'): Section
    {
        return Section::make('Orientation')
            ->schema([
                self::preview($field),
                self::radio($field, $default)->hiddenLabel(),
            ]);
    }
}
