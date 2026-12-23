<?php

namespace App\Filament\Concerns;

use App\Models\StudentFeeInvoice;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The "Discount" part of a fee collection form: one discount (waiver) on
 * the total bill of the fees being paid. The Amount box is kept at the
 * total minus the discount; the payment action spreads the discount over
 * the invoices, newest first.
 */
trait CollectsFeePaymentWaivers
{
    /**
     * The fee counter's total bill of the selected invoices, kept in a
     * hidden field so the discount and amount need no query of their own.
     *
     * @return array{0: Hidden, 1: TextEntry}
     */
    protected static function selectedInvoicesTotalComponents(): array
    {
        return [
            Hidden::make('invoices_due')
                ->dehydrated(false),
            TextEntry::make('invoices_total_bill')
                ->label('Total Bill')
                ->helperText('বাছাই করা invoice-গুলোর মোট বকেয়া')
                ->state(fn (Get $get): string => '৳'.number_format((float) $get('invoices_due'), 2))
                ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('invoice_ids'))),
        ];
    }

    /**
     * The fee counter's discount box - shown once invoices are selected.
     */
    protected static function invoiceTotalWaiverInput(): TextInput
    {
        return self::totalWaiverInput(fn (Get $get): float => (float) $get('invoices_due'))
            ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('invoice_ids')));
    }

    /**
     * One discount on the whole bill, up to the bill. $totalDue is evaluated
     * like any Filament closure and gives the bill the discount comes off.
     */
    protected static function totalWaiverInput(Closure $totalDue): TextInput
    {
        return TextInput::make('total_waiver')
            ->label('Discount (ঐচ্ছিক)')
            ->helperText('মোট বিলের উপর ছাড় - টাকার অঙ্কে, মোট বিল পর্যন্ত দেওয়া যায়। ছাড় না দিলে ফাঁকা রাখুন।')
            ->numeric()
            ->minValue(0)
            ->maxValue($totalDue)
            ->validationMessages(['max' => 'Discount মোট বিলের বেশি হতে পারে না।'])
            ->prefix('৳')
            ->placeholder('0')
            ->live(onBlur: true)
            ->afterStateUpdated(fn (Get $get, Set $set, Component $component) => $set(
                'amount_paid',
                self::amountAfterWaiver((float) $component->evaluate($totalDue), $get('total_waiver')),
            ));
    }

    /**
     * Shown once a discount is given.
     */
    protected static function waiverReasonInput(): Textarea
    {
        return Textarea::make('waiver_reason')
            ->label('Discount Reason')
            ->helperText('ঐচ্ছিক - কেন ছাড় দেওয়া হলো (invoice-এর Waiver Reason-এ জমা থাকবে)।')
            ->nullable()
            ->rows(2)
            ->visible(fn (Get $get): bool => (float) $get('total_waiver') > 0)
            ->columnSpanFull();
    }

    /**
     * Work out the total bill of the selected invoices and refill the Amount
     * box with it, less any discount already typed.
     *
     * @param  array<int, int|string>|null  $invoiceIds
     */
    protected static function syncSelectedInvoicesTotal(Get $get, Set $set, ?array $invoiceIds): void
    {
        $invoiceIds = array_values(array_filter((array) $invoiceIds));

        if ($invoiceIds === []) {
            $set('invoices_due', null);
            $set('total_waiver', null);
            $set('amount_paid', null);

            return;
        }

        $totalDue = round((float) StudentFeeInvoice::with('payments')
            ->whereIn('id', $invoiceIds)
            ->get()
            ->sum(fn (StudentFeeInvoice $invoice): float => $invoice->outstanding_amount), 2);

        $set('invoices_due', number_format($totalDue, 2, '.', ''));
        $set('amount_paid', self::amountAfterWaiver($totalDue, $get('total_waiver')));
    }

    /**
     * Clear the bill, discount and amount (and any fee package chosen) when
     * the student changes.
     */
    protected static function resetFeePaymentTotals(Set $set): void
    {
        $set('fee_package_id', null);
        $set('fee_structure_ids', []);
        $set('waive_previous_dues', false);
        $set('previous_dues_paid', null);
        $set('invoice_ids', []);
        $set('invoices_due', null);
        $set('total_waiver', null);
        $set('amount_paid', null);
    }

    /**
     * What is left to pay after the discount - never below zero.
     */
    protected static function amountAfterWaiver(float $totalDue, mixed $waiver): string
    {
        return number_format(max(0, $totalDue - max(0, (float) $waiver)), 2, '.', '');
    }
}
