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
 * The "Discount" part of a fee collection form: one row per fee being paid
 * with its due and an optional discount (stored as a waiver on the invoice).
 * The Amount box is kept at the dues minus the discounts. The fee counter
 * keys its rows by invoice; promotion, whose invoices don't exist yet, by
 * fee line.
 */
trait CollectsFeePaymentWaivers
{
    /**
     * The fee counter's discount table - one row per selected invoice.
     */
    protected static function invoiceWaiversRepeater(): Repeater
    {
        return self::feeWaiversRepeater('invoice_waivers', 'invoice_id')
            ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('invoice_ids')));
    }

    /**
     * @param  string  $name  the repeater's state path (top level of the form)
     * @param  string  $keyField  the hidden field naming what each row is for
     */
    protected static function feeWaiversRepeater(string $name, string $keyField): Repeater
    {
        return Repeater::make($name)
            ->label('Discount (ঐচ্ছিক)')
            ->helperText('কোনো ফি-তে ছাড় দিতে চাইলে Discount ঘরে টাকার অঙ্ক লিখুন - বকেয়া পর্যন্ত দেওয়া যায়। ছাড় না দিলে ফাঁকা রাখুন।')
            ->table([
                TableColumn::make('Fee'),
                TableColumn::make('Due')
                    ->alignment(Alignment::End)
                    ->width('9rem'),
                TableColumn::make('Discount')
                    ->alignment(Alignment::End)
                    ->width('10rem'),
            ])
            ->schema([
                Hidden::make($keyField),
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
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateAmountAfterWaivers($get, $set, '../../', $name)),
            ])
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->columnSpanFull();
    }

    /**
     * Shown once any row has a discount.
     */
    protected static function waiverReasonInput(string $repeaterName = 'invoice_waivers'): Textarea
    {
        return Textarea::make('waiver_reason')
            ->label('Discount Reason')
            ->helperText('ঐচ্ছিক - কেন ছাড় দেওয়া হলো (invoice-এর Waiver Reason-এ জমা থাকবে)।')
            ->nullable()
            ->rows(2)
            ->visible(fn (Get $get): bool => self::totalWaiver($get($repeaterName)) > 0)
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

        $rows = $invoiceIds === [] ? [] : StudentFeeInvoice::with(['feeType', 'payments'])
            ->whereIn('id', $invoiceIds)
            ->orderBy('year')
            ->orderByRaw('COALESCE(month, 13)')
            ->orderBy('id')
            ->get()
            ->map(fn (StudentFeeInvoice $invoice): array => [
                'key' => $invoice->id,
                'label' => ($invoice->feeType?->name ?? 'Fee').' | '.($invoice->month
                    ? Carbon::createFromFormat('!m', (string) $invoice->month)->format('M').' '.$invoice->year
                    : (string) $invoice->year),
                'due' => $invoice->outstanding_amount,
            ])
            ->all();

        self::syncFeeWaiverRows($get, $set, 'invoice_waivers', 'invoice_id', 'invoice_', $rows);
    }

    /**
     * Put one discount row per fee line in the repeater, keeping a discount
     * already typed for a line that is still there, and refill the Amount
     * box (empty when there is no line).
     *
     * @param  string  $rowKeyPrefix  each row's state key is this plus the line key ('invoice_12')
     * @param  list<array{key: int|string, label: string, due: float}>  $lines
     */
    protected static function syncFeeWaiverRows(Get $get, Set $set, string $repeaterName, string $keyField, string $rowKeyPrefix, array $lines): void
    {
        $typedWaivers = collect((array) ($get($repeaterName) ?? []))
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row[$keyField] ?? null))
            ->mapWithKeys(fn (array $row): array => [(string) $row[$keyField] => $row['waiver'] ?? null]);

        $rows = collect($lines)
            ->mapWithKeys(fn (array $line): array => [$rowKeyPrefix.str_replace('-', '_', (string) $line['key']) => [
                $keyField => $line['key'],
                'invoice' => $line['label'],
                'due' => number_format($line['due'], 2, '.', ''),
                'waiver' => $typedWaivers[(string) $line['key']] ?? null,
            ]])
            ->all();

        $set($repeaterName, $rows);
        $set('amount_paid', $rows === [] ? null : self::amountAfterWaivers($rows));
    }

    /**
     * Refill the Amount box after a discount changed. $pathToForm leads from
     * where the field sits back to the form's top level ('../../' from a row).
     */
    protected static function recalculateAmountAfterWaivers(Get $get, Set $set, string $pathToForm = '', string $repeaterName = 'invoice_waivers'): void
    {
        $set($pathToForm.'amount_paid', self::amountAfterWaivers((array) ($get($pathToForm.$repeaterName) ?? [])));
    }

    /**
     * The discount typed on each row, keyed by what the row is for - blank
     * and zero discounts left out.
     *
     * @return array<string, float>
     */
    protected static function waiversByKey(mixed $rows, string $keyField): array
    {
        return collect(is_array($rows) ? $rows : [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row[$keyField] ?? null))
            ->mapWithKeys(fn (array $row): array => [(string) $row[$keyField] => round(max(0, (float) ($row['waiver'] ?? 0)), 2)])
            ->filter(fn (float $waiver): bool => $waiver > 0)
            ->all();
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

    protected static function totalWaiver(mixed $rows): float
    {
        return (float) collect(is_array($rows) ? $rows : [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->sum(fn (array $row): float => max(0, (float) ($row['waiver'] ?? 0)));
    }
}
