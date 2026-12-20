<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Whose signature prints over "Class Teacher" on a class's exam documents -
 * chosen per class, apart for the marksheet and for the tabulation sheet and
 * exam report.
 */
enum ClassTeacherSignatureMode: string implements HasLabel
{
    case ClassTeacher = 'class_teacher'; // পুরো ক্লাসের একজন ক্লাস টিচার
    case BySection = 'by_section'; // প্রতিটা সেকশনের নিজের ক্লাস টিচার

    public function getLabel(): string
    {
        return match ($this) {
            self::ClassTeacher => 'একজন ক্লাস টিচার',
            self::BySection => 'সেকশন অনুযায়ী',
        };
    }
}
