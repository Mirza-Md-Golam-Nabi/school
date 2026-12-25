<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The public examinations whose result a testimonial can carry.
 */
enum BoardExam: string implements HasLabel
{
    case Ssc = 'ssc';
    case SscVocational = 'ssc_vocational';
    case Dakhil = 'dakhil';
    case Hsc = 'hsc';
    case HscVocational = 'hsc_vocational';
    case Alim = 'alim';

    public function getLabel(): string
    {
        return $this->labelFor('bn');
    }

    public function labelFor(string $language): string
    {
        [$bengali, $english] = match ($this) {
            self::Ssc => ['এসএসসি', 'SSC'],
            self::SscVocational => ['এসএসসি (ভোকেশনাল)', 'SSC (Vocational)'],
            self::Dakhil => ['দাখিল', 'Dakhil'],
            self::Hsc => ['এইচএসসি', 'HSC'],
            self::HscVocational => ['এইচএসসি (ভোকেশনাল)', 'HSC (Vocational)'],
            self::Alim => ['আলিম', 'Alim'],
        };

        return $language === 'en' ? $english : $bengali;
    }
}
