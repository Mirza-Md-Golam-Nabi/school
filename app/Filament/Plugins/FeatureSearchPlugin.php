<?php

namespace App\Filament\Plugins;

use App\Http\Controllers\FeatureSearchController;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Route;

/**
 * The feature search of the admin and teacher panels: a "মেনু খুঁজুন" button in the topbar and
 * Ctrl+K open a popup that says where in the panel a menu or feature is,
 * how to do it (from the user guide) and finds students by name or ID.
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
        $panelId = $panel->getId();

        $panel
            ->authenticatedRoutes(function (): void {
                Route::get('/feature-search', [FeatureSearchController::class, 'search'])->name('feature-search');
                Route::post('/feature-search/misses', [FeatureSearchController::class, 'logMiss'])->name('feature-search.misses');
            })
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => view('filament.shared.feature-search-trigger')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => auth()->check()
                    ? view('filament.shared.feature-search', [
                        'searchUrl' => route("filament.{$panelId}.feature-search"),
                        'missUrl' => route("filament.{$panelId}.feature-search.misses"),
                    ])->render()
                    : '',
            );
    }

    public function boot(Panel $panel): void {}
}
