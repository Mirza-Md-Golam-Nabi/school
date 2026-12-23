<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How the new class numbers its rolls, for the "passed students keep their
 * merit roll, failed students get the next free roll" promotion policy.
 * It follows the class the students go to: a split it does not have
 * (e.g. Section in a class without sections) counts the whole class.
 */
enum PromotionRollScope: string implements HasLabel
{
    /** পুরো ক্লাসে একটাই রোল তালিকা - merit = class rank */
    case WholeClass = 'class';

    /** প্রতিটা section-এ আলাদা রোল - merit = section rank */
    case Section = 'section';

    /** প্রতিটা group-এ আলাদা রোল - promote শেষে "Group অনুযায়ী রোল সাজান" */
    case Group = 'group';

    public function getLabel(): string
    {
        return match ($this) {
            self::WholeClass => 'পুরো ক্লাস (একটাই রোল তালিকা)',
            self::Section => 'Section অনুযায়ী (প্রতিটা section-এ 1 থেকে)',
            self::Group => 'Group অনুযায়ী (প্রতিটা group-এ 1 থেকে)',
        };
    }
}
