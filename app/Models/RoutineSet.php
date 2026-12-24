<?php

namespace App\Models;

use App\Enums\WeekDay;
use App\Support\Routine\RoutineDays;
use App\Support\Routine\RoutineRows;
use Database\Factories\RoutineSetFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One class routine - e.g. "Secondary Routine 2027": its classes, working
 * days and its own period timings (a primary morning shift and a secondary
 * day shift have different periods).
 */
class RoutineSet extends Model
{
    /** @use HasFactory<RoutineSetFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'name',
        'session_year',
        'working_days',
        'class_rooms',
        'max_teacher_periods_per_day',
        'is_active',
        'published_at',
    ];

    protected $casts = [
        'session_year' => 'integer',
        'working_days' => 'array',
        'class_rooms' => 'array',
        'max_teacher_periods_per_day' => 'integer',
        'is_active' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classes::class, 'routine_set_classes', 'routine_set_id', 'class_id')
            ->withTimestamps()
            ->orderBy('classes.order');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(RoutinePeriod::class)->orderBy('sort_order')->orderBy('start_time');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RoutineEntry::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * The working days in week order (Saturday first).
     *
     * @return list<WeekDay>
     */
    public function workingDays(): array
    {
        return RoutineDays::ordered($this->working_days ?? []);
    }

    /**
     * The room a class (or section) sits in for this routine, if one is set.
     */
    public function classRoom(int $classId, ?int $sectionId): ?string
    {
        $room = $this->class_rooms[RoutineRows::key($classId, $sectionId)] ?? null;

        return filled($room) ? trim((string) $room) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('routine_set')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." class routine \"{$this->name}\".");
    }
}
