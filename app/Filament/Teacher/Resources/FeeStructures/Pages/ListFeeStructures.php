<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Actions\CopyFeeStructuresToSessionYearAction;
use App\Actions\GenerateMonthlyFeeInvoicesAction;
use App\Actions\GenerateOneTimeFeeInvoicesAction;
use App\Filament\Resources\FeeStructures\Pages\ListFeeStructures as AdminListFeeStructures;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use App\Models\Classes;
use App\Models\FeeStructure;
use App\Models\FeeType;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;

/**
 * The admin's class cards of fee structures, for the teacher's own classes
 * only - generating invoices and copying to a new session cover those
 * classes alone.
 */
class ListFeeStructures extends AdminListFeeStructures
{
    protected static string $resource = FeeStructureResource::class;

    /**
     * @return array{classes: Collection<int, Classes>}
     */
    protected function getViewData(): array
    {
        $classes = parent::getViewData()['classes']
            ->filter(fn (Classes $class): bool => in_array($class->id, FeeStructureResource::ownClassIds(), true))
            ->values();

        return ['classes' => $classes];
    }

    protected function getHeaderActions(): array
    {
        return [
            self::generateInvoicesAction(),
            Action::make('copyToNewSession')
                ->label('Copy to New Session')
                ->icon('heroicon-o-document-duplicate')
                ->color('warning')
                ->visible(fn (): bool => FeeStructureResource::canCreate())
                ->fillForm(function (): array {
                    $latestYear = $this->ownSessionYears()->first();

                    return [
                        'from_year' => $latestYear,
                        'to_year' => $latestYear ? $latestYear + 1 : null,
                    ];
                })
                ->schema([
                    Select::make('from_year')
                        ->label('Copy From Session Year')
                        ->options(fn (): array => $this->ownSessionYears()->mapWithKeys(fn (int $year): array => [$year => $year])->all())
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
                ->modalHeading('Copy to New Session - আমার ক্লাস')
                ->modalDescription('আপনার ক্লাসের নির্বাচিত সেশনের সব active fee structure নতুন সেশনে কপি হবে। পুরনো সেশনের structure যেমন আছে তেমনই থাকবে।')
                ->modalSubmitActionLabel('Copy')
                ->action(function (array $data): void {
                    $copied = 0;
                    $skipped = 0;

                    foreach (FeeStructureResource::ownClassIds() as $classId) {
                        $result = app(CopyFeeStructuresToSessionYearAction::class)->handle((int) $data['from_year'], (int) $data['to_year'], $classId);
                        $copied += $result['copied'];
                        $skipped += $result['skipped'];
                    }

                    Notification::make()
                        ->title('Fee structures copied')
                        ->body("Copied: {$copied} | Skipped (already exists in {$data['to_year']}): {$skipped}")
                        ->success()
                        ->send();
                }),
            Action::make('create')
                ->label('Add Fee Structure')
                ->url(FeeStructureResource::getUrl('create'))
                ->icon('heroicon-o-plus')
                ->visible(fn (): bool => FeeStructureResource::canCreate()),
        ];
    }

    /**
     * "Generate Invoices" for the teacher's own classes - monthly for a month, or a
     * one-time fee of a session. Also offered on the teacher's Fee Invoices page.
     */
    public static function generateInvoicesAction(): Action
    {
        return Action::make('generateInvoices')
            ->label('Generate Invoices')
            ->icon('heroicon-o-document-plus')
            ->color('success')
            ->visible(fn (): bool => FeeStructureResource::canGenerateInvoices())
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
                Select::make('month')
                    ->label('Month')
                    ->options(fn () => collect(range(1, 12))
                        ->mapWithKeys(fn (int $m) => [$m => Carbon::create()->month($m)->format('F')]))
                    ->native(false)
                    ->default(now()->month)
                    ->visible(fn (Get $get): bool => $get('invoice_type') === 'monthly')
                    ->required(fn (Get $get): bool => $get('invoice_type') === 'monthly'),
                Select::make('fee_type_id')
                    ->label('Fee Type')
                    ->options(fn () => FeeType::where('is_monthly', false)->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->native(false)
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('invoice_type') === 'one_time')
                    ->required(fn (Get $get): bool => $get('invoice_type') === 'one_time'),
                Select::make('year')
                    ->label('Year')
                    ->options(fn () => collect(range(now()->year - 1, now()->year + 1))
                        ->mapWithKeys(fn (int $y) => [$y => $y]))
                    ->native(false)
                    ->default(now()->year)
                    ->helperText(fn (Get $get): ?string => $get('invoice_type') === 'one_time'
                        ? 'One-time ফি-তে এটা সেশন বছর - কলেজে (একাদশ-দ্বাদশ) 2026 মানে 2026-27 সেশন।'
                        : 'মাসিক ফি-তে ক্যালেন্ডার বছর - কলেজের ক্লাসে মাসটা যে সেশনে পড়ে সেই সেশনের fee structure ধরা হয়।')
                    ->required(),
            ])
            ->modalHeading('Generate Invoices - আমার ক্লাস')
            ->modalDescription('শুধু আপনার ক্লাসের শিক্ষার্থীদের ইনভয়েস তৈরি হবে। যার আগেই আছে সে বাদ যাবে।')
            ->modalSubmitActionLabel('Generate')
            ->action(function (array $data): void {
                $generated = 0;
                $skipped = 0;

                if ($data['invoice_type'] === 'monthly') {
                    foreach (FeeStructureResource::ownClassIds() as $classId) {
                        $result = app(GenerateMonthlyFeeInvoicesAction::class)->handle((int) $data['month'], (int) $data['year'], $classId);
                        $generated += $result['generated'];
                        $skipped += $result['skipped'];
                    }
                } else {
                    FeeStructure::query()
                        ->whereIn('class_id', FeeStructureResource::ownClassIds())
                        ->where('fee_type_id', $data['fee_type_id'])
                        ->where('session_year', $data['year'])
                        ->where('is_active', true)
                        ->get()
                        ->each(function (FeeStructure $structure) use (&$generated, &$skipped): void {
                            $result = app(GenerateOneTimeFeeInvoicesAction::class)->handle($structure);
                            $generated += $result['generated'];
                            $skipped += $result['skipped'];
                        });
                }

                Notification::make()
                    ->title('Invoices generated')
                    ->body("Generated: {$generated} | Skipped (already exists): {$skipped}")
                    ->success()
                    ->send();
            });
    }

    /**
     * @return Collection<int, int>
     */
    private function ownSessionYears(): Collection
    {
        return FeeStructure::query()
            ->whereIn('class_id', FeeStructureResource::ownClassIds())
            ->distinct()
            ->orderByDesc('session_year')
            ->pluck('session_year');
    }
}
