<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The papers a school gives a student without changing the student's status:
 * unlike a transfer certificate, none of them closes the student's login.
 */
enum StudentCertificateType: string implements HasColor, HasLabel
{
    case Studentship = 'studentship'; // প্রত্যয়নপত্র - এই প্রতিষ্ঠানে পড়ে বা পড়ত

    public function getLabel(): string
    {
        return match ($this) {
            self::Studentship => 'প্রত্যয়নপত্র (Studentship)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Studentship => 'info',
        };
    }

    /**
     * What the certificate number starts with: SC-2026-0001.
     */
    public function numberPrefix(): string
    {
        return match ($this) {
            self::Studentship => 'SC',
        };
    }

    /**
     * The heading printed on the certificate.
     */
    public function title(string $language): string
    {
        return match ($this) {
            self::Studentship => $language === 'en' ? 'STUDENTSHIP CERTIFICATE' : 'প্রত্যয়নপত্র',
        };
    }

    /**
     * 'P' for portrait, 'L' for landscape.
     */
    public function orientation(): string
    {
        return match ($this) {
            self::Studentship => 'P',
        };
    }
}
