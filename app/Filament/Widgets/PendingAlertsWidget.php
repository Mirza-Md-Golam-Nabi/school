<?php

namespace App\Filament\Widgets;

use App\Actions\CalculateFeeDuesAction;
use App\Enums\LeaveApplicationStatus;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\LeaveApplications\LeaveApplicationResource;
use App\Filament\Resources\StudentFeeInvoices\StudentFeeInvoiceResource;
use App\Models\Exam;
use App\Models\LeaveApplication;
use Filament\Widgets\Widget;

class PendingAlertsWidget extends Widget
{
    protected string $view = 'filament.widgets.pending-alerts';

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = [
        'default' => 'full',
    ];

    protected static bool $isLazy = false;

    /**
     * Each alert links to a page, so it only shows to users who may open that page.
     *
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        $unpublishedExams = Exam::query()
            ->inCurrentSessionOrCarriedOver()
            ->where('is_published', false)
            ->where('end_date', '<', today()->addDay()->toDateString())
            ->count();

        $pendingLeaves = LeaveApplication::query()
            ->where('status', LeaveApplicationStatus::Pending)
            ->count();

        $dues = app(CalculateFeeDuesAction::class)->handle();
        $overdueInvoices = $dues['payable_count'];
        $totalDue = $dues['total_due'];

        $alerts = [];

        if ($unpublishedExams > 0 && ExamResource::canViewAny()) {
            $alerts[] = [
                'label' => __('Exam Finished, Result Not Published'),
                'count' => $this->formatCount($unpublishedExams),
                'icon' => 'heroicon-o-clipboard-document-check',
                'color' => 'warning',
                'url' => ExamResource::getUrl('index'),
            ];
        }

        if ($pendingLeaves > 0 && LeaveApplicationResource::canViewAny()) {
            $alerts[] = [
                'label' => __('Leave Application Pending'),
                'count' => $this->formatCount($pendingLeaves),
                'icon' => 'heroicon-o-envelope-open',
                'color' => 'info',
                'url' => LeaveApplicationResource::getUrl('index'),
            ];
        }

        if ($overdueInvoices > 0 && StudentFeeInvoiceResource::canViewAny()) {
            $alerts[] = [
                'label' => __('Due Fee (:count invoices)', ['count' => $this->localizeNumber($overdueInvoices)]),
                'count' => '৳ '.number_format($totalDue),
                'icon' => 'heroicon-o-banknotes',
                'color' => 'danger',
                'url' => StudentFeeInvoiceResource::getUrl('index'),
            ];
        }

        return ['alerts' => $alerts];
    }

    protected function formatCount(int $count): string
    {
        return app()->isLocale('bn')
            ? $this->localizeNumber($count).' টি'
            : (string) $count;
    }

    protected function localizeNumber(int $number): string
    {
        return app()->isLocale('bn')
            ? convertEnglishToBengali((string) $number)
            : (string) $number;
    }
}
