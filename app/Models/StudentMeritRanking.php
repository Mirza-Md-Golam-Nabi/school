<?php

namespace App\Models;

use App\Traits\OrdersByStudentRoll;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMeritRanking extends Model
{
    use OrdersByStudentRoll;

    protected $fillable = [
        'exam_id',
        'student_id',
        'class_id',
        'section_id',
        'total_marks',
        'attendance_marks',
        'attendance_full_marks',
        'gpa',
        'class_rank',
        'section_rank',
    ];

    protected $casts = [
        'total_marks' => 'float',
        'attendance_marks' => 'float',
        'attendance_full_marks' => 'float',
        'gpa' => 'float',
    ];

    /**
     * Whether the student passed the exam: a failed one has no rank or GPA 0.
     */
    public function isPassed(): bool
    {
        return $this->class_rank !== null && (float) $this->gpa > 0;
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id');
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }
}
