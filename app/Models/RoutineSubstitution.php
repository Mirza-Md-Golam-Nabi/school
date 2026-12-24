<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who takes one routine period on one date in place of its teacher.
 */
class RoutineSubstitution extends Model
{
    protected $fillable = [
        'date',
        'routine_entry_id',
        'absent_teacher_id',
        'substitute_teacher_id',
        'note',
        'assigned_by',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(RoutineEntry::class, 'routine_entry_id');
    }

    public function absentTeacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'absent_teacher_id');
    }

    public function substituteTeacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'substitute_teacher_id');
    }
}
