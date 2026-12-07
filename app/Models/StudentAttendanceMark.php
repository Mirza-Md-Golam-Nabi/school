<?php

namespace App\Models;

use App\Traits\LogsRelationLabels;
use Database\Factories\StudentAttendanceMarkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A student's attendance marks in one exam, written by hand for a result
 * rule whose attendance part is not worked out from the days present.
 *
 * Without a subject the number counts in every subject; with one, only in
 * that subject - a main subject's number is shared out among its papers
 * (Bangla 1st / 2nd Paper) in the exam.
 */
class StudentAttendanceMark extends Model
{
    /** @use HasFactory<StudentAttendanceMarkFactory> */
    use HasFactory;

    use LogsActivity;
    use LogsRelationLabels;

    protected $fillable = [
        'exam_id',
        'student_id',
        'subject_id',
        'marks',
        'entered_by',
    ];

    protected $casts = [
        'marks' => 'float',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['marks', 'exam_id', 'student_id', 'subject_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('student_attendance_mark')
            ->setDescriptionForEvent(function (string $eventName): string {
                $examLabel = Exam::activityLabelFor($this->exam_id) ?? "Exam #{$this->exam_id}";
                $studentLabel = self::studentActivityLabel($this->student_id) ?? "Student #{$this->student_id}";
                $subjectLabel = $this->subject_id ? (self::subjectActivityLabel($this->subject_id) ?? "Subject #{$this->subject_id}") : 'all subjects';

                return ucfirst($eventName)." attendance marks for \"{$studentLabel}\" in \"{$examLabel}\", {$subjectLabel} ({$this->marks}).";
            });
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'exam_id' => fn (int|string|null $id): ?string => Exam::activityLabelFor($id),
            'student_id' => fn (int|string|null $id): ?string => self::studentActivityLabel($id),
            'subject_id' => fn (int|string|null $id): ?string => self::subjectActivityLabel($id),
        ];
    }

    /**
     * "Name (Roll: 7)" of a student, looked up once per request.
     */
    private static function studentActivityLabel(int|string|null $studentId): ?string
    {
        if ($studentId === null) {
            return null;
        }

        return self::cachedActivityLabel("student_label|{$studentId}", function () use ($studentId): ?string {
            $student = StudentProfile::withTrashed()->with('user:id,name')->find($studentId);

            return $student ? "{$student->user?->name} (Roll: {$student->roll_no})" : null;
        });
    }

    private static function subjectActivityLabel(int|string|null $subjectId): ?string
    {
        if ($subjectId === null) {
            return null;
        }

        return self::cachedActivityLabel("subject_label|{$subjectId}", fn (): ?string => Subject::withTrashed()->find($subjectId)?->name);
    }
}
