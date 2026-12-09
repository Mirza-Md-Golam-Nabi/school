<?php

namespace App\Filament\Concerns;

use App\Models\StudentFeeInvoice;
use Carbon\Carbon;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;

/**
 * The "Discount" part of the fee collection form: one row per selected
 * invoice with its due and an optional discount (stored as a waiver on the
 * invoice). The Amount box is kept at the selected dues minus the discounts.
 */
trait CollectsFeePaymentWaivers
{
    protected static function invoiceWaiversRepeater(): Repeater
    {
        return Repeater::make('invoice_waivers')
            ->label('Discount (ঐচ্ছিক)')
            ->helperText('কোনো invoice-এ ছাড় দিতে চাইলে Discount ঘরে টাকার অঙ্ক লিখুন - বকেয়া পর্যন্ত দেওয়া যায়। ছাড় না দিলে ফাঁকা রাখুন।')
            ->table([
                TableColumn::make('Invoice'),
                TableColumn::make('Due')
                    ->alignment(Alignment::End)
                    ->width('9rem'),
                TableColumn::make('Discount')
                    ->alignment(Alignment::End)
                    ->width('10rem'),
            ])
            ->schema([
                Hidden::make('invoice_id'),
                TextInput::make('invoice')
                    ->hiddenLabel()
                    ->readOnly()
                    ->dehydrated(false),
                TextInput::make('due')
                    ->hiddenLabel()
                    ->prefix('৳')
                    ->readOnly()
                    ->dehydrated(false),
                TextInput::make('waiver')
                    ->hiddenLabel()
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(fn (Get $get): float => (float) $get('due'))
                    ->validationMessages(['max' => 'Discount বকেয়ার বেশি হতে পারে না।'])
                    ->prefix('৳')
                    ->placeholder('0')
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateAmountAfterWaivers($get, $set, '../../')),
            ])
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('invoice_ids')))
            ->columnSpanFull();
    }

    protected static function waiverReasonInput(): Textarea
    {
        return Textarea::make('waiver_reason')
            ->label('Discount Reason')
            ->helperText('ঐচ্ছিক - কেন ছাড় দেওয়া হলো (invoice-এর Waiver Reason-এ জমা থাকবে)।')
            ->nullable()
            ->rows(2)
            ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && self::totalWaiver($get('invoice_waivers')) > 0)
            ->columnSpanFull();
    }

    /**
     * Rebuild the discount rows for the selected invoices - a discount already
     * typed for an invoice that is still selected is kept - and refill the
     * Amount box.
     *
     * @param  array<int, int|string>|null  $invoiceIds
     */
    protected static function syncInvoiceWaiverRows(Get $get, Set $set, ?array $invoiceIds): void
    {
        $invoiceIds = array_values(array_filter((array) $invoiceIds));

        if ($invoiceIds === []) {
            $set('invoice_waivers', []);
            $set('amount_paid', null);

            return;
        }

        $typedWaivers = collect((array) ($get('invoice_waivers') ?? []))
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['invoice_id'] ?? null))
            ->mapWithKeys(fn (array $row): array => [(int) $row['invoice_id'] => $row['waiver'] ?? null]);

        $rows = StudentFeeInvoice::with(['feeType', 'payments'])
            ->whereIn('id', $invoiceIds)
            ->orderBy('year')
            ->orderByRaw('COALESCE(month, 13)')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (StudentFeeInvoice $invoice): array => ["invoice_{$invoice->id}" => [
                'invoice_id' => $invoice->id,
                'invoice' => ($invoice->feeType?->name ?? 'Fee').' | '.($invoice->month
                    ? Carbon::createFromFormat('!m', (string) $invoice->month)->format('M').' '.$invoice->year
                    : (string) $invoice->year),
                'due' => number_format($invoice->outstanding_amount, 2, '.', ''),
                'waiver' => $typedWaivers[$invoice->id] ?? null,
            ]])
            ->all();

        $set('invoice_waivers', $rows);
        $set('amount_paid', self::amountAfterWaivers($rows));
    }

    /**
     * Refill the Amount box after a discount changed. $pathToForm leads from
     * where the field sits back to the form's top level ('../../' from a row).
     */
    protected static function recalculateAmountAfterWaivers(Get $get, Set $set, string $pathToForm = ''): void
    {
        $set($pathToForm.'amount_paid', self::amountAfterWaivers((array) ($get($pathToForm.'invoice_waivers') ?? [])));
    }

    /**
     * @param  array<array-key, mixed>  $rows
     */
    private static function amountAfterWaivers(array $rows): string
    {
        $amount = collect($rows)
            ->filter(fn (mixed $row): bool => is_array($row))
            ->sum(fn (array $row): float => max(0, (float) ($row['due'] ?? 0) - min((float) ($row['due'] ?? 0), max(0, (float) ($row['waiver'] ?? 0)))));

        return number_format($amount, 2, '.', '');
    }

    private static function totalWaiver(mixed $rows): float
    {
        return (float) collect(is_array($rows) ? $rows : [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->sum(fn (array $row): float => max(0, (float) ($row['waiver'] ?? 0)));
    }
}
