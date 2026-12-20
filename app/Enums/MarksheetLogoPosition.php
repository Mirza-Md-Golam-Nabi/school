<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where the institute's logo prints in the header of a marksheet or of an
 * exam sheet (LogoSheet).
 */
enum MarksheetLogoPosition: string implements HasLabel
{
    case Top = 'top';
    case Left = 'left';

    public function getLabel(): string
    {
        return match ($this) {
            self::Top => 'উপরে মাঝখানে (নামের উপরে)',
            self::Left => 'বাম পাশে',
        };
    }
}
