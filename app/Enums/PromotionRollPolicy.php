<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How the roll number is pre-filled when students of a class are promoted
 * (or repeat). Admins can still change any roll on the promotion page.
 */
enum PromotionRollPolicy: string implements HasLabel
{
    case Merit = 'merit';
    case KeepCurrent = 'keep_current';
    /** পাস করা ছাত্র merit rank পায়, ফেল করা ছাত্র যে আগে আসে সে পরের ফাঁকা রোল */
    case MeritThenSerial = 'merit_then_serial';

    public function getLabel(): string
    {
        return match ($this) {
            self::Merit => 'Merit অনুযায়ী (Main পরীক্ষার মেধাক্রম)',
            self::KeepCurrent => 'আগের রোল থাকবে',
            self::MeritThenSerial => 'পাস করলে Merit, ফেল করলে ক্রমানুসারে পরের রোল',
        };
    }
}
