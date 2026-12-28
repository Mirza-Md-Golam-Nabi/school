<?php

namespace App\Traits;

use App\Models\RfidCard;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * For profile models whose people punch attendance with an RFID card (student,
 * teacher, staff). Numbers are only changed through SaveCardNumbersAction.
 */
trait HasRfidCard
{
    public static function bootHasRfidCard(): void
    {
        static::forceDeleted(function (self $profile): void {
            $profile->rfidCard()->delete();
        });
    }

    public function rfidCard(): MorphOne
    {
        return $this->morphOne(RfidCard::class, 'holder');
    }

    public function cardNumber(): ?string
    {
        return $this->rfidCard?->card_number;
    }
}
