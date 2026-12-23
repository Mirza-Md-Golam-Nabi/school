<?php

namespace App\Filament\Plugins;

use App\Http\Controllers\AdminFeatureSearchController;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Route;

/**
 * The admin panel's feature search: a "খুঁজুন" button in the topbar and
 * Ctrl+K open a popup that says where in the panel a menu or feature is.
 */
class FeatureSearchPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'feature-search';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->authenticatedRoutes(function (): void {
                Route::get('/feature-search', AdminFeatureSearchController::class)->name('feature-search');
            })
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => view('filament.shared.feature-search-trigger')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => auth()->check()
                    ? view('filament.shared.feature-search', ['searchUrl' => route('filament.admin.feature-search')])->render()
                    : '',
            );
    }

    public function boot(Panel $panel): void {}
}
