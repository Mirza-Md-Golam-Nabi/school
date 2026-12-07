<?php

namespace App\Filament\Concerns;

use App\Enums\BatchYear;
use App\Models\Classes;
use App\Support\AcademicSession;

/**
 * For the per-class promotion pages: shows which session the students are
 * promoted from and to (e.g. "Session 2026-27 → 2027-28" for college), and
 * warns when that session is still running - between January and June a
 * college class's current students are mid-session, not ready to promote.
 */
trait DescribesPromotionSession
{
    public function getSubheading(): ?string
    {
        $class = $this->resolveClass();

        if (! $class || ! $this->year) {
            return null;
        }

        $subheading = self::promotionSessionText($class, $this->year);

        if ($this->year >= $class->currentSessionYear()) {
            $endsOn = AcademicSession::periodFor($this->year, $class)['end']->format('M Y');

            $subheading .= " · সতর্কতা: এই সেশন এখনো চলছে ({$endsOn} পর্যন্ত) - সাধারণত সেশন শেষে promote করা হয়।";
        }

        return $subheading;
    }

    /**
     * "Session 2026 → 2027" - or for Class 9-12, whose students keep their
     * batch session, just the batch: "Session 2025-26", noting on a stage's
     * first-year class that moving up does not change it.
     */
    public static function promotionSessionText(Classes $class, int $year): string
    {
        if ($class->hasBatchSession()) {
            return 'Session '.$class->sessionLabel($year)
                .($class->batch_year === BatchYear::First ? ' (ব্যাচ সেশন বদলাবে না)' : '');
        }

        return 'Session '.$class->sessionLabel($year).' → '.$class->sessionLabel($year + 1);
    }
}
