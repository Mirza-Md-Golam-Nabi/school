<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Class + group-এ একটা subject কীভাবে নেওয়া হয়:
 * - Compulsory: group-এর সবাই নেয়
 * - Optional: student নিজে বাছাই করে - main বা 4th (additional) যেকোনোটা হিসেবে
 * - MainOnly: শুধু main optional হিসেবে বাছাই করা যায় (HSC মানবিকের অর্থনীতি)
 * - ExtraOnly: শুধু 4th (additional) হিসেবে বাছাই করা যায় (ইসলাম শিক্ষা)
 */
enum SubjectType: string implements HasColor, HasLabel
{
    case Compulsory = 'compulsory';
    case Optional = 'optional';
    case MainOnly = 'main_only';
    case ExtraOnly = 'extra_only';

    public function getLabel(): string
    {
        return match ($this) {
            self::Compulsory => 'Compulsory',
            self::Optional => 'Main or 4th',
            self::MainOnly => 'Main only',
            self::ExtraOnly => '4th only',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Compulsory => 'danger',
            self::Optional => 'warning',
            self::MainOnly => 'info',
            self::ExtraOnly => 'success',
        };
    }

    /**
     * Student নিজে বাছাই করে নেয় (compulsory নয়) - student_optional_subjects-এ
     * তার choice থাকলেই সে subject-টা নেয়।
     */
    public function isChosenByStudent(): bool
    {
        return $this !== self::Compulsory;
    }

    /**
     * Group-এর main optional তালিকায় আসে।
     */
    public function canBeMain(): bool
    {
        return in_array($this, [self::Optional, self::MainOnly], true);
    }

    /**
     * 4th (additional) subject-এর তালিকায় আসে।
     */
    public function canBeExtra(): bool
    {
        return in_array($this, [self::Optional, self::ExtraOnly], true);
    }

    /**
     * Main তালিকায় আসে এমন ধরনগুলো (query-র জন্য)।
     *
     * @return list<self>
     */
    public static function mainTypes(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->canBeMain()));
    }

    /**
     * 4th তালিকায় আসে এমন ধরনগুলো (query-র জন্য)।
     *
     * @return list<self>
     */
    public static function extraTypes(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->canBeExtra()));
    }
}
