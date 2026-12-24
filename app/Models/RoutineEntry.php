<?php

namespace App\Models;

use App\Enums\WeekDay;
use Database\Factories\RoutineEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one class (or section, or group of it) studies in one period of one
 * day: the subject and the teacher.
 */
class RoutineEntry extends Model
{
    /** @use HasFactory<RoutineEntryFactory> */
    use HasFactory;

    protected $fillable = [
        'routine_set_id',
        'routine_period_id',
        'day',
        'class_id',
        'section_id',
        'group_id',
        'subject_id',
        'teacher_id',
        'room',
        'is_auto',
    ];

    protected $casts = [
        'day' => WeekDay::class,
        'is_auto' => 'boolean',
    ];

    public function routineSet(): BelongsTo
    {
        return $this->belongsTo(RoutineSet::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(RoutinePeriod::class, 'routine_period_id');
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }

    /**
     * The room the period is held in: the cell's own room (e.g. a lab), or
     * else the room of its class / section in the routine. Needs routineSet.
     */
    public function effectiveRoom(): ?string
    {
        if (filled($this->room)) {
            return trim($this->room);
        }

        return $this->routineSet?->classRoom((int) $this->class_id, $this->section_id ? (int) $this->section_id : null);
    }

    /**
     * "Class 9 - A" / "Class 9" - the class and section the entry belongs to.
     */
    public function classSectionLabel(): string
    {
        $className = $this->class?->display_name ?? '';

        return $this->section ? "{$className} - {$this->section->name}" : $className;
    }
}
