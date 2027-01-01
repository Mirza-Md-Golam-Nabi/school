<?php

namespace App\Filament\Resources\FeePayments\Actions;

use App\Filament\Plugins\FeePaymentSlipPlugin;
use App\Models\FeePayment;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * The buttons that open a payment's slip page (Print, Share, Download),
 * shared by the admin and teacher panels.
 */
class FeePaymentSlipActions
{
    /**
     * The printer icon on a payment's table row.
     */
    public static function row(): Action
    {
        return Action::make('printSlip')
            ->label('Print Slip')
            ->icon(Heroicon::OutlinedPrinter)
            ->iconButton()
            ->url(fn (FeePayment $record): string => FeePaymentSlipPlugin::url($record))
            ->openUrlInNewTab()
            ->visible(fn (FeePayment $record): bool => filled($record->payment_batch_id));
    }

    /**
     * The button in the notification shown right after a payment is taken.
     */
    public static function notification(FeePayment $payment): Action
    {
        return Action::make('paymentSlip')
            ->label('Payment Slip')
            ->icon(Heroicon::OutlinedPrinter)
            ->url(FeePaymentSlipPlugin::url($payment))
            ->openUrlInNewTab()
            ->button();
    }
}
