<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\RoutinePeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One period of a routine set - "1st Period 10:00-10:40" - or a break.
 */
class RoutinePeriod extends Model
{
    /** @use HasFactory<RoutinePeriodFactory> */
    use HasFactory;

    protected $fillable = [
        'routine_set_id',
        'sort_order',
        'name',
        'start_time',
        'end_time',
        'is_break',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_break' => 'boolean',
    ];

    public function routineSet(): BelongsTo
    {
        return $this->belongsTo(RoutineSet::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RoutineEntry::class);
    }

    /**
     * Minutes since midnight the period starts at.
     */
    public function startMinute(): int
    {
        return self::minuteOf($this->start_time);
    }

    /**
     * Minutes since midnight the period ends at.
     */
    public function endMinute(): int
    {
        return self::minuteOf($this->end_time);
    }

    /**
     * Whether this period and another share any minute of the clock - the
     * test for a teacher clash, whatever the periods' numbers.
     */
    public function overlaps(self $other): bool
    {
        return $this->startMinute() < $other->endMinute() && $other->startMinute() < $this->endMinute();
    }

    /**
     * "10:00 - 10:40" (12-hour clock: "10:00 AM - 10:40 AM" when asked).
     */
    public function timeRange(bool $twelveHour = false): string
    {
        $format = $twelveHour ? 'g:i A' : 'H:i';

        return Carbon::parse($this->start_time)->format($format).' - '.Carbon::parse($this->end_time)->format($format);
    }

    private static function minuteOf(?string $time): int
    {
        if (! $time) {
            return 0;
        }

        [$hour, $minute] = array_map('intval', array_pad(explode(':', $time), 2, 0));

        return $hour * 60 + $minute;
    }
}
