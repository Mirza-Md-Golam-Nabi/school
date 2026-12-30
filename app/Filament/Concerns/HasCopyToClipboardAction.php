<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\Concerns\CopyButton;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

trait HasCopyToClipboardAction
{
    /**
     * An icon-only, label-less button that copies $value to the clipboard -
     * for pasting a one-time secret (like a device API token) out of a notification.
     */
    protected static function copyToClipboardAction(string $name, string $value): Action
    {
        return Action::make($name)
            ->label('Copy')
            ->icon(Heroicon::OutlinedClipboard)
            ->iconButton()
            ->color('gray')
            ->alpineClickHandler(CopyButton::script($value));
    }
}
