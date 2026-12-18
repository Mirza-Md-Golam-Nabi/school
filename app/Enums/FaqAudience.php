<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Who a FAQ is written for. The admin panel shows every FAQ; the teacher
 * panel shows only the teacher ones.
 */
enum FaqAudience: string implements HasLabel
{
    case Admin = 'admin';
    case Teacher = 'teacher';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Teacher => 'Teacher',
        };
    }
}
