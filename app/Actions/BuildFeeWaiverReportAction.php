<?php

namespace App\Actions;

use App\Enums\InvoiceStatus;
use App\Models\Classes;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\StudentFeeInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The waiver & discount report: how much of the billed fee was let go, and
 * where - assigned discounts (ছাড়), one-off waivers (মওকুফ) and defaults.
 *
 * A student's class is the class they were in for the invoice's session:
 * their class history row for that year, or their current class when there
 * is none (the running session).
 *
 * Filters: year (invoice session), class, section and fee type narrow all
 * three; the date range narrows waivers (the day given) and defaults (the
 * day marked); "given by" narrows waivers only. Discounts have no date of
 * their own - they come with the invoice.
 *
 * @phpstan-type Filters array{year?: ?int, class_id?: ?int, section_id?: ?int, fee_type_id?: ?int, given_by?: ?int, from?: ?Carbon, until?: ?Carbon}
 */
class BuildFeeWaiverReportAction
{
    public const CLASS_COLUMN = 'COALESCE(history.class_id, students.current_class_id)';

    public const SECTION_COLUMN = 'CASE WHEN history.id IS NULL THEN students.current_section_id ELSE history.section_id END';

    /**
     * @param  Filters  $filters
     * @return array{discount: float, waiver: float, default: float, total: float}
     */
    public function summary(array $filters): array
    {
        $discount = round((float) $this->invoiceQuery($filters)->sum('invoices.discount_amount'), 2);
        $waiver = round((float) $this->waiverQuery($filters)->sum('fee_waivers.amount'), 2);
        $default = round((float) $this->defaultQuery($filters)->sum('invoices.default_amount'), 2);

        return [
            'discount' => $discount,
            'waiver' => $waiver,
            'default' => $default,
            'total' => round($discount + $waiver + $default, 2),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return Collection<int, array{label: string, discount: float, waiver: float, default: float, total: float}>
     */
    public function byClass(array $filters): Collection
    {
        $classes = Classes::query()->orderBy('order')->get();

        return $this->grouped($filters, self::CLASS_COLUMN)
            ->sortBy(fn (array $row, int|string $classId): int => (int) ($classes->firstWhere('id', $classId)?->order ?? PHP_INT_MAX))
            ->map(fn (array $row, int|string $classId): array => ['label' => $classes->firstWhere('id', $classId)?->name ?? '-', ...$row])
            ->values();
    }

    /**
     * @param  Filters  $filters
     * @return Collection<int, array{label: string, discount: float, waiver: float, default: float, total: float}>
     */
    public function byFeeType(array $filters): Collection
    {
        $feeTypes = FeeType::query()->pluck('name', 'id');

        return $this->grouped($filters, 'invoices.fee_type_id')
            ->map(fn (array $row, int|string $feeTypeId): array => ['label' => $feeTypes[$feeTypeId] ?? '-', ...$row])
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Waivers only - discounts and defaults are not "given" by a person here.
     *
     * @param  Filters  $filters
     * @return Collection<int, array{label: string, count: int, waiver: float}>
     */
    public function byGiver(array $filters): Collection
    {
        $users = User::query()->pluck('name', 'id');

        return $this->waiverQuery($filters)
            ->selectRaw('fee_waivers.given_by as giver_id, COUNT(*) as waiver_count, COALESCE(SUM(fee_waivers.amount), 0) as total')
            ->groupBy('fee_waivers.given_by')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->giver_id ? ($users[$row->giver_id] ?? '-') : 'Unknown',
                'count' => (int) $row->waiver_count,
                'waiver' => round((float) $row->total, 2),
            ])
            ->sortByDesc('waiver')
            ->values();
    }

    /**
     * Every waiver row in the filters, with the student's class of that
     * session as report_class_id - for the detail list and the downloads.
     *
     * @param  Filters  $filters
     */
    public function waiverQuery(array $filters): Builder
    {
        $query = FeeWaiver::query()
            ->join('student_fee_invoices as invoices', 'invoices.id', '=', 'fee_waivers.invoice_id')
            ->when($filters['given_by'] ?? null, fn (Builder $query, int $userId) => $query->where('fee_waivers.given_by', $userId))
            ->when($filters['from'] ?? null, fn (Builder $query, Carbon $date) => $query->where('fee_waivers.given_at', '>=', $date->toDateString()))
            ->when($filters['until'] ?? null, fn (Builder $query, Carbon $date) => $query->where('fee_waivers.given_at', '<=', $date->toDateString()));

        return $this->withStudentClass($query, $filters);
    }

    /**
     * Invoices in the filters (for discounts).
     *
     * @param  Filters  $filters
     */
    public function invoiceQuery(array $filters): Builder
    {
        return $this->withStudentClass(StudentFeeInvoice::query()->from('student_fee_invoices as invoices'), $filters);
    }

    /**
     * Defaulted invoices in the filters, by the day they were marked.
     *
     * @param  Filters  $filters
     */
    public function defaultQuery(array $filters): Builder
    {
        return $this->invoiceQuery($filters)
            ->where('invoices.status', InvoiceStatus::Defaulted)
            ->when($filters['from'] ?? null, fn (Builder $query, Carbon $date) => $query->where('invoices.defaulted_at', '>=', $date->copy()->startOfDay()))
            ->when($filters['until'] ?? null, fn (Builder $query, Carbon $date) => $query->where('invoices.defaulted_at', '<=', $date->copy()->endOfDay()));
    }

    /**
     * Joins the invoice's student and their class history row of the
     * invoice's session, and applies the invoice-side filters. The query
     * must already have the invoice as "invoices".
     *
     * @param  Filters  $filters
     */
    private function withStudentClass(Builder $query, array $filters): Builder
    {
        return $query
            ->join('student_profiles as students', 'students.id', '=', 'invoices.student_id')
            ->leftJoin('student_class_history as history', fn ($join) => $join
                ->on('history.student_id', '=', 'students.id')
                ->on('history.session_year', '=', 'invoices.year'))
            ->when($filters['year'] ?? null, fn (Builder $query, int $year) => $query->where('invoices.year', $year))
            ->when($filters['fee_type_id'] ?? null, fn (Builder $query, int $feeTypeId) => $query->where('invoices.fee_type_id', $feeTypeId))
            ->when($filters['class_id'] ?? null, fn (Builder $query, int $classId) => $query->where(fn (Builder $query) => $query
                ->where('history.class_id', $classId)
                ->orWhere(fn (Builder $query) => $query->whereNull('history.id')->where('students.current_class_id', $classId))))
            ->when($filters['section_id'] ?? null, fn (Builder $query, int $sectionId) => $query->where(fn (Builder $query) => $query
                ->where('history.section_id', $sectionId)
                ->orWhere(fn (Builder $query) => $query->whereNull('history.id')->where('students.current_section_id', $sectionId))));
    }

    /**
     * Discount, waiver and default summed by one grouping expression.
     *
     * @param  Filters  $filters
     * @return Collection<int|string, array{discount: float, waiver: float, default: float, total: float}>
     */
    private function grouped(array $filters, string $groupExpression): Collection
    {
        $sum = fn (Builder $query, string $column): Collection => $query
            ->selectRaw("{$groupExpression} as group_key, COALESCE(SUM({$column}), 0) as total")
            ->groupByRaw($groupExpression)
            ->toBase()
            ->pluck('total', 'group_key');

        $discounts = $sum($this->invoiceQuery($filters)->where('invoices.discount_amount', '>', 0), 'invoices.discount_amount');
        $waivers = $sum($this->waiverQuery($filters), 'fee_waivers.amount');
        $defaults = $sum($this->defaultQuery($filters), 'invoices.default_amount');

        return $discounts->keys()
            ->merge($waivers->keys())
            ->merge($defaults->keys())
            ->filter(fn ($key): bool => $key !== null && $key !== '')
            ->unique()
            ->mapWithKeys(function ($key) use ($discounts, $waivers, $defaults): array {
                $discount = round((float) ($discounts[$key] ?? 0), 2);
                $waiver = round((float) ($waivers[$key] ?? 0), 2);
                $default = round((float) ($defaults[$key] ?? 0), 2);

                return [$key => [
                    'discount' => $discount,
                    'waiver' => $waiver,
                    'default' => $default,
                    'total' => round($discount + $waiver + $default, 2),
                ]];
            })
            ->filter(fn (array $row): bool => $row['total'] !== 0.0);
    }
}
