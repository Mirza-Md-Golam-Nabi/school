<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a fee waiver (মওকুফ) was given.
 */
enum FeeWaiverSource: string implements HasLabel
{
    /** At the fee counter, while collecting a payment (promotion fee collection too). */
    case Counter = 'counter';

    /** By editing the invoice's Waiver field. */
    case Invoice = 'invoice';

    /** Moved from an old one-off Discount by fees:move-extra-discount-to-waiver. */
    case OldDiscount = 'old_discount';

    public function getLabel(): string
    {
        return match ($this) {
            self::Counter => 'Fee Counter',
            self::Invoice => 'Invoice Edit',
            self::OldDiscount => 'Old Discount',
        };
    }
}
