<?php

namespace App\Support;

use App\Models\Classes;

/**
 * The classes a testimonial is given for: the last class of each stage.
 */
class TestimonialClasses
{
    /**
     * Class 5, 8, 10 and 12 - `classes.order` is the class number.
     */
    public const DEFAULT_CLASS_ORDERS = [5, 8, 10, 12];

    /**
     * Classes whose students sit a board examination.
     */
    private const BOARD_CLASS_ORDERS = [10, 12];

    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        return Classes::query()->whereIn('order', self::DEFAULT_CLASS_ORDERS)->pluck('id')->all();
    }

    public static function hasBoardExam(?Classes $class): bool
    {
        return in_array($class?->order, self::BOARD_CLASS_ORDERS, true);
    }
}
