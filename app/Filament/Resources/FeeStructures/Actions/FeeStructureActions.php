<?php

namespace App\Filament\Resources\FeeStructures\Actions;

use App\Actions\CopyFeeStructuresToSessionYearAction;
use App\Actions\GenerateMonthlyFeeInvoicesAction;
use App\Actions\GenerateOneTimeFeeInvoicesForAllClassesAction;
use App\Models\FeeStructure;
use App\Models\FeeType;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;

/**
 * The fee structure page's "Generate Invoices" and "Copy to New Session"
 * header actions - one build for the admin (every class) and the class
 * teacher (own classes only, given by $classIdsUsing).
 */
class FeeStructureActions
{
    /**
     * @param  (Closure(): array<int, int>)|null  $classIdsUsing  null = every class
     */
    public static function generateInvoices(?Closure $classIdsUsing = null): Action
    {
        return Action::make('generateInvoices')
            ->label('Generate Invoices')
            ->icon('heroicon-o-document-plus')
            ->color('success')
            ->schema([
                Select::make('invoice_type')
                    ->label('Invoice Type')
                    ->options([
                        'monthly' => 'Monthly Fee',
                        'one_time' => 'One-Time Fee',
                    ])
                    ->native(false)
                    ->live()
                    ->default('monthly')
                    ->required(),
                self::monthSelect()
                    ->visible(fn (Get $get): bool => $get('invoice_type') === 'monthly')
                    ->required(fn (Get $get): bool => $get('invoice_type') === 'monthly'),
                Select::make('fee_type_id')
                    ->label('Fee Type')
                    ->options(fn () => FeeType::where('is_monthly', false)->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->native(false)
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('invoice_type') === 'one_time')
                    ->required(fn (Get $get): bool => $get('invoice_type') === 'one_time'),
                self::yearSelect()
                    ->helperText(fn (Get $get): ?string => $get('invoice_type') === 'one_time'
                        ? 'One-time ফি-তে এটা সেশন বছর - কলেজে (একাদশ-দ্বাদশ) 2026 মানে 2026-27 সেশন।'
                        : 'মাসিক ফি-তে ক্যালেন্ডার বছর - কলেজের ক্লাসে মাসটা যে সেশনে পড়ে সেই সেশনের fee structure ধরা হয়।'),
            ])
            ->modalHeading($classIdsUsing ? 'Generate Invoices - আমার ক্লাস' : 'Generate Invoices - All Classes')
            ->modalDescription($classIdsUsing
                ? 'শুধু আপনার ক্লাসের শিক্ষার্থীদের ইনভয়েস তৈরি হবে। যার আগেই আছে সে বাদ যাবে।'
                : 'This will generate invoices for every active class. Students who already have an invoice for the selected period will be skipped.')
            ->modalSubmitActionLabel('Generate')
            ->action(function (array $data) use ($classIdsUsing): void {
                $classIds = $classIdsUsing ? $classIdsUsing() : null;

                if ($data['invoice_type'] === 'monthly') {
                    $result = self::sumResults(
                        $classIds ?? [null],
                        fn (?int $classId): array => app(GenerateMonthlyFeeInvoicesAction::class)->handle((int) $data['month'], (int) $data['year'], $classId),
                    );
                    $title = 'Monthly invoices generated';
                } else {
                    $result = app(GenerateOneTimeFeeInvoicesForAllClassesAction::class)
                        ->handle((int) $data['fee_type_id'], (int) $data['year'], $classIds);
                    $title = 'One-time invoices generated';
                }

                Notification::make()
                    ->title($title)
                    ->body("Generated: {$result['generated']} | Skipped (already exists): {$result['skipped']}")
                    ->success()
                    ->send();
            });
    }

    /**
     * @param  (Closure(): array<int, int>)|null  $classIdsUsing  null = every class
     * @param  (Closure(): string)|null  $scopeNameUsing  the heading's "for whom", e.g. one class's name
     */
    public static function copyToNewSession(?Closure $classIdsUsing = null, ?Closure $scopeNameUsing = null, ?string $whoseStructures = null): Action
    {
        $sessionYears = fn (): Collection => self::sessionYears($classIdsUsing ? $classIdsUsing() : null);

        return Action::make('copyToNewSession')
            ->label('Copy to New Session')
            ->icon('heroicon-o-document-duplicate')
            ->color('warning')
            ->fillForm(function () use ($sessionYears): array {
                $latestYear = $sessionYears()->first();

                return [
                    'from_year' => $latestYear,
                    'to_year' => $latestYear ? $latestYear + 1 : null,
                ];
            })
            ->schema([
                Select::make('from_year')
                    ->label('Copy From Session Year')
                    ->options(fn (): array => $sessionYears()->mapWithKeys(fn (int $year): array => [$year => $year])->all())
                    ->native(false)
                    ->required(),
                TextInput::make('to_year')
                    ->label('New Session Year')
                    ->numeric()
                    ->minValue(2000)
                    ->maxValue(2100)
                    ->different('from_year')
                    ->required(),
            ])
            ->modalHeading(fn (): string => 'Copy to New Session - '.($scopeNameUsing ? $scopeNameUsing() : ($classIdsUsing ? 'আমার ক্লাস' : 'All Classes')))
            ->modalDescription(($whoseStructures ?? ($classIdsUsing ? 'আপনার ক্লাসের' : 'সব ক্লাসের')).' নির্বাচিত সেশনের সব active fee structure নতুন সেশনে কপি হবে। পুরনো সেশনের structure যেমন আছে তেমনই থাকবে।')
            ->modalSubmitActionLabel('Copy')
            ->action(function (array $data) use ($classIdsUsing): void {
                $result = self::sumResults(
                    $classIdsUsing ? $classIdsUsing() : [null],
                    fn (?int $classId): array => app(CopyFeeStructuresToSessionYearAction::class)->handle((int) $data['from_year'], (int) $data['to_year'], $classId),
                );

                Notification::make()
                    ->title('Fee structures copied')
                    ->body("Copied: {$result['copied']} | Skipped (already exists in {$data['to_year']}): {$result['skipped']}")
                    ->success()
                    ->send();
            });
    }

    public static function monthSelect(): Select
    {
        return Select::make('month')
            ->label('Month')
            ->options(fn () => collect(range(1, 12))
                ->mapWithKeys(fn (int $m) => [$m => Carbon::create()->month($m)->format('F')]))
            ->native(false)
            ->default(now()->month);
    }

    /**
     * Last, this and next year.
     */
    public static function yearSelect(): Select
    {
        return Select::make('year')
            ->label('Year')
            ->options(fn () => collect(range(now()->year - 1, now()->year + 1))
                ->mapWithKeys(fn (int $y) => [$y => $y]))
            ->native(false)
            ->default(now()->year)
            ->required();
    }

    /**
     * Session years that have fee structures, newest first.
     *
     * @param  array<int, int>|null  $classIds  null = every class
     * @return Collection<int, int>
     */
    public static function sessionYears(?array $classIds = null): Collection
    {
        return FeeStructure::query()
            ->when($classIds !== null, fn ($query) => $query->whereIn('class_id', $classIds))
            ->distinct()
            ->orderByDesc('session_year')
            ->pluck('session_year');
    }

    /**
     * Runs the action once per class (null = all classes at once) and adds up its counts.
     *
     * @param  array<int, int|null>  $classIds
     * @param  Closure(?int): array<string, int>  $run
     * @return array<string, int>
     */
    private static function sumResults(array $classIds, Closure $run): array
    {
        $totals = [];

        foreach ($classIds as $classId) {
            foreach ($run($classId) as $key => $count) {
                $totals[$key] = ($totals[$key] ?? 0) + $count;
            }
        }

        return $totals + ['generated' => 0, 'copied' => 0, 'skipped' => 0];
    }
}
