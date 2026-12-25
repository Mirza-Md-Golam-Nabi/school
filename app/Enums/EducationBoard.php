<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The education boards of Bangladesh.
 */
enum EducationBoard: string implements HasLabel
{
    case Dhaka = 'dhaka';
    case Rajshahi = 'rajshahi';
    case Cumilla = 'cumilla';
    case Jashore = 'jashore';
    case Chattogram = 'chattogram';
    case Barishal = 'barishal';
    case Sylhet = 'sylhet';
    case Dinajpur = 'dinajpur';
    case Mymensingh = 'mymensingh';
    case Madrasah = 'madrasah';
    case Technical = 'technical';

    public function getLabel(): string
    {
        return $this->labelFor('bn');
    }

    public function labelFor(string $language): string
    {
        [$bengali, $english] = match ($this) {
            self::Dhaka => ['ঢাকা শিক্ষা বোর্ড', 'Dhaka Education Board'],
            self::Rajshahi => ['রাজশাহী শিক্ষা বোর্ড', 'Rajshahi Education Board'],
            self::Cumilla => ['কুমিল্লা শিক্ষা বোর্ড', 'Cumilla Education Board'],
            self::Jashore => ['যশোর শিক্ষা বোর্ড', 'Jashore Education Board'],
            self::Chattogram => ['চট্টগ্রাম শিক্ষা বোর্ড', 'Chattogram Education Board'],
            self::Barishal => ['বরিশাল শিক্ষা বোর্ড', 'Barishal Education Board'],
            self::Sylhet => ['সিলেট শিক্ষা বোর্ড', 'Sylhet Education Board'],
            self::Dinajpur => ['দিনাজপুর শিক্ষা বোর্ড', 'Dinajpur Education Board'],
            self::Mymensingh => ['ময়মনসিংহ শিক্ষা বোর্ড', 'Mymensingh Education Board'],
            self::Madrasah => ['বাংলাদেশ মাদ্রাসা শিক্ষা বোর্ড', 'Bangladesh Madrasah Education Board'],
            self::Technical => ['বাংলাদেশ কারিগরি শিক্ষা বোর্ড', 'Bangladesh Technical Education Board'],
        };

        return $language === 'en' ? $english : $bengali;
    }
}
