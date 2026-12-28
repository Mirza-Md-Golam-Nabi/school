<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * How the students of a class are arranged in the card number Excel and PDF.
 */
enum CardListOrder: string implements HasDescription, HasLabel
{
    case SectionWise = 'section';
    case GroupWise = 'group';

    public function getLabel(): string
    {
        return match ($this) {
            self::SectionWise => 'Section wise',
            self::GroupWise => 'Group wise',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::SectionWise => 'Section A-র সব রোল, তারপর B, তারপর C। সেকশন না থাকলে শুধু রোল অনুযায়ী।',
            self::GroupWise => 'Science, Commerce, Arts আলাদা আলাদা, প্রতি গ্রুপে সেকশন তারপর রোল। গ্রুপ না থাকলে Section wise-এর মতোই।',
        };
    }
}
