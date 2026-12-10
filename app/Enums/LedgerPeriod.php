<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Carbon;

/**
 * Quick date ranges for money pages (Account Ledger, Fund Transactions,
 * Account Statement). Every range ends today at the latest - there are no
 * future entries to show.
 */
enum LedgerPeriod: string implements HasLabel
{
    case Today = 'today';
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case ThisYear = 'this_year';
    case AllTime = 'all';
    case Custom = 'custom';

    public function getLabel(): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::ThisMonth => 'This Month',
            self::LastMonth => 'Last Month',
            self::ThisYear => 'This Year',
            self::AllTime => 'All Time',
            self::Custom => 'Custom',
        };
    }

    /**
     * The first and last day of the period; null on a side means no limit.
     * Custom takes the given dates as they are.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function range(?string $from = null, ?string $until = null): array
    {
        return match ($this) {
            self::Today => [today(), today()],
            self::ThisMonth => [today()->startOfMonth(), today()],
            self::LastMonth => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            self::ThisYear => [today()->startOfYear(), today()],
            self::AllTime => [null, null],
            self::Custom => [
                filled($from) ? Carbon::parse($from)->startOfDay() : null,
                filled($until) ? Carbon::parse($until)->startOfDay() : null,
            ],
        };
    }

    /**
     * Read a period filter's state: {period, from, until}. Dates without a
     * period (an older link) count as Custom; nothing at all is the default.
     *
     * @param  array{period?: ?string, from?: ?string, until?: ?string}|null  $state
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function rangeFromState(?array $state, self $default = self::ThisMonth): array
    {
        return self::fromState($state, $default)->range($state['from'] ?? null, $state['until'] ?? null);
    }

    /**
     * @param  array{period?: ?string, from?: ?string, until?: ?string}|null  $state
     */
    public static function fromState(?array $state, self $default = self::ThisMonth): self
    {
        $period = self::tryFrom((string) ($state['period'] ?? ''));

        if ($period) {
            return $period;
        }

        return filled($state['from'] ?? null) || filled($state['until'] ?? null) ? self::Custom : $default;
    }

    /**
     * "1 Dec 2026 - 10 Dec 2026", or "All Time".
     *
     * @param  array{0: ?Carbon, 1: ?Carbon}  $range
     */
    public static function rangeLabel(array $range): string
    {
        [$from, $until] = $range;

        if (! $from && ! $until) {
            return self::AllTime->getLabel();
        }

        return ($from?->format('j M Y') ?? '...').' - '.($until?->format('j M Y') ?? '...');
    }
}
