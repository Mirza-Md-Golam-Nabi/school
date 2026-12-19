<?php

namespace App\Filament\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;

/**
 * Gets a panel's users to turn on push notifications on their device. A
 * browser never lets a site switch them on by itself - the person has to press
 * "Allow" - so a bar stays above every page until they do. With popup() a
 * dialog also opens once a day; without it the bar can be put off for a week.
 */
class PushNotificationPlugin implements Plugin
{
    protected bool $hasPopup = false;

    public static function make(): static
    {
        return app(static::class);
    }

    public function popup(bool $condition = true): static
    {
        $this->hasPopup = $condition;

        return $this;
    }

    public function getId(): string
    {
        return 'push-notification';
    }

    public function register(Panel $panel): void
    {
        $viewData = [
            'panelId' => $panel->getId(),
            'hasPopup' => $this->hasPopup,
        ];

        $panel
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): string => auth()->check() ? view('filament.shared.webpush-bar', $viewData)->render() : '',
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => auth()->check() ? view('filament.shared.webpush-subscribe', $viewData)->render() : '',
            );
    }

    public function boot(Panel $panel): void {}
}
