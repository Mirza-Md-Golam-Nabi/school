<?php

namespace App\Filament\Resources\StudentFeeInvoices\Widgets;

use App\Actions\CalculateFeeReconciliationAction;
use App\Filament\Pages\FeeWaiverReport;
use App\Models\StudentFeeInvoice;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FeeReconciliationWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = [
        'default' => 'full',
    ];

    protected int|array|null $columns = [
        'default' => 2,
        'md' => 3,
        'xl' => 5,
    ];

    /**
     * Invoice session year; null = every year.
     */
    public ?int $year = null;

    protected ?string $description = 'মোট বিল = আদায় + মওকুফ + Default + আদায়যোগ্য বকেয়া';

    protected function getHeading(): ?string
    {
        return $this->year ? "Fee হিসাব ({$this->year} সালের invoice)" : 'Fee হিসাব (সব সময়ের)';
    }

    /**
     * The stats section, with a year picker and a link to the waiver report
     * beside its heading.
     */
    public function getSectionContentComponent(): Component
    {
        /** @var Section $section */
        $section = parent::getSectionContentComponent();

        return $section->afterHeader([
            View::make('filament.resources.student-fee-invoices.widgets.fee-reconciliation-header')
                ->viewData([
                    'years' => StudentFeeInvoice::query()->distinct()->orderByDesc('year')->pluck('year'),
                    'reportUrl' => FeeWaiverReport::canAccess() ? FeeWaiverReport::getUrl() : null,
                ]),
        ]);
    }

    public function updatedYear(): void
    {
        $this->cachedStats = null;
    }

    protected function getStats(): array
    {
        $summary = app(CalculateFeeReconciliationAction::class)->handle($this->year);

        $compact = ['class' => '!py-3 !px-3 sm:!px-4'];

        return [
            Stat::make('মোট বিল', self::money($summary['billed']))
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->extraAttributes($compact),

            Stat::make('আদায়', self::money($summary['collected']))
                ->description('Account-এ জমা হয়েছে')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->extraAttributes($compact),

            Stat::make('মওকুফ', self::money($summary['waived']))
                ->icon('heroicon-o-minus-circle')
                ->color('gray')
                ->extraAttributes($compact),

            Stat::make('Default (অনাদায়ী)', self::money($summary['defaulted']))
                ->description('আদায়ের আশা নেই')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->extraAttributes($compact),

            Stat::make('আদায়যোগ্য বকেয়া', self::money($summary['receivable']))
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->extraAttributes($compact),
        ];
    }

    private static function money(float $amount): string
    {
        return '৳'.number_format($amount, 0);
    }
}
