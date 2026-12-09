<?php

namespace App\Actions\Concerns;

use App\Models\StudentProfile;

trait ResolvesFeeDiscount
{
    private function resolveDiscount(StudentProfile $student, int $feeTypeId, float $originalAmount, int $year): float
    {
        $studentDiscount = $student->feeDiscounts
            ->where('fee_type_id', $feeTypeId)
            ->where('session_year', $year)
            ->first();

        return $studentDiscount?->discount?->amountFor($originalAmount) ?? 0.0;
    }
}
