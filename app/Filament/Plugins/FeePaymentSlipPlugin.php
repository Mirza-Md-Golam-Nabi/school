<?php

namespace App\Filament\Plugins;

use App\Http\Controllers\FeePaymentSlipPdfController;
use App\Models\FeePayment;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

/**
 * The payment slip page with its own Print, Share and Download buttons. It is
 * a route of each panel, not one shared URL, so it stays inside the scope of
 * the panel's installed app, where the browser's print menu is missing.
 */
class FeePaymentSlipPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'fee-payment-slip';
    }

    public function register(Panel $panel): void
    {
        $panel->authenticatedRoutes(function (): void {
            Route::get('/fee-payments/{batchId}/slip', [FeePaymentSlipPdfController::class, 'page'])
                ->middleware('can:view-fee-payment-slip,batchId')
                ->name('fee-payments.slip');
        });
    }

    public function boot(Panel $panel): void {}

    /**
     * The payment's slip page in the panel being used.
     */
    public static function url(FeePayment $payment): string
    {
        return Filament::getCurrentOrDefaultPanel()->route('fee-payments.slip', ['batchId' => $payment->payment_batch_id]);
    }
}
