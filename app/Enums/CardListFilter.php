<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Who of the chosen people goes into the card number Excel or PDF.
 */
enum CardListFilter: string implements HasLabel
{
    case WithoutCard = 'without_card';
    case WithCard = 'with_card';
    case Everyone = 'everyone';

    public function getLabel(): string
    {
        return match ($this) {
            self::WithoutCard => 'Only those without a card number',
            self::WithCard => 'Only those with a card number',
            self::Everyone => 'Full list',
        };
    }
}
