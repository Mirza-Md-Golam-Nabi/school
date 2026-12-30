<?php

namespace App\Filament\Resources\Concerns;

use Closure;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

/**
 * A small button beside a value that copies it to the clipboard. Only the
 * button copies: a click on the value itself still opens the table row.
 */
class CopyButton
{
    /**
     * For ->suffix() of a TextColumn or TextEntry.
     */
    public static function suffix(string $label): Closure
    {
        return fn (?string $state): ?HtmlString => filled($state)
            ? new HtmlString(view('filament.shared.copy-button', [
                'label' => $label,
                'script' => static::script($state),
            ])->render())
            : null;
    }

    public static function script(string $value): string
    {
        return 'window.navigator.clipboard.writeText('.Js::from($value).');'
            .'$tooltip('.Js::from('Copied!').', { theme: $store.theme, timeout: 1500 })';
    }
}
