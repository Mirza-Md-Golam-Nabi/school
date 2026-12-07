<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Who an exam's marks / result go to: every student, the students the admin
 * picks, or only those whose guardian hasn't had it by SMS yet (a push never
 * counts as having it).
 */
enum ExamNotificationAudience: string implements HasLabel
{
    case All = 'all';
    case Selected = 'selected';
    case SmsNotReceived = 'sms_not_received';

    public function getLabel(): string
    {
        return match ($this) {
            self::All => 'সবাইকে',
            self::Selected => 'নির্দিষ্ট ছাত্র',
            self::SmsNotReceived => 'যারা আগে SMS পায়নি',
        };
    }

    /**
     * The audience from a stored / submitted value - a form can hand back
     * either the enum or its string value. Anything unknown means everyone.
     */
    public static function fromState(mixed $value): self
    {
        return $value instanceof self ? $value : (self::tryFrom((string) $value) ?? self::All);
    }
}
