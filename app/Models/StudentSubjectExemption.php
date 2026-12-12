<?php

namespace App\Models;

use App\Traits\LogsRelationLabels;
use Database\Factories\StudentSubjectExemptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A subject a student does not sit, by academic rule (e.g. 4 students of
 * Class 8 skip Agriculture). The subject counts nowhere for that student:
 * not in the GPA's divisor, the total marks or the overall pass/fail; the
 * marks sheet leaves the student out and the marksheet prints "Exempted".
 *
 * subject_id is the class's subject (the main subject of papers - both its
 * papers are exempted). exam_id null = every exam of the session.
 */
class StudentSubjectExemption extends Model
{
    /** @use HasFactory<StudentSubjectExemptionFactory> */
    use HasFactory;

    use LogsActivity;
    use LogsRelationLabels;

    protected $fillable = [
        'student_id',
        'class_id',
        'session_year',
        'subject_id',
        'exam_id',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'class_id' => 'integer',
        'session_year' => 'integer',
        'subject_id' => 'integer',
        'exam_id' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The exemptions that hold in one class's session: the whole-year ones,
     * and - given an exam - that exam's own.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeApplyingTo(Builder $query, int $classId, int $sessionYear, ?int $examId = null): Builder
    {
        return $query
            ->where('class_id', $classId)
            ->where('session_year', $sessionYear)
            ->where(fn (Builder $query) => $query
                ->whereNull('exam_id')
                ->when($examId !== null, fn (Builder $query) => $query->orWhere('exam_id', $examId)));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeApplyingToExam(Builder $query, Exam $exam): Builder
    {
        return $query->applyingTo((int) $exam->class_id, (int) $exam->session_year, (int) $exam->id);
    }

    /**
     * Who is exempted from what in an exam.
     *
     * @return Collection<int, Collection<int, int>> student_id → the class subject IDs they are exempted from, keyed by subject ID
     */
    public static function subjectIdsByStudentForExam(Exam $exam): Collection
    {
        return static::query()
            ->applyingToExam($exam)
            ->get(['student_id', 'subject_id'])
            ->groupBy('student_id')
            ->map(fn (Collection $exemptions): Collection => $exemptions->pluck('subject_id', 'subject_id')->map(fn (mixed $id): int => (int) $id));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('student_subject_exemption')
            ->setDescriptionForEvent(fn (string $eventName): string => $this->activityLogDescription($eventName));
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'student_id' => fn (int|string|null $id): ?string => $id === null ? null : StudentProfile::withTrashed()->with('user')->find($id)?->user?->name,
            'class_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Classes::class, $id),
            'subject_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Subject::class, $id),
            'exam_id' => fn (int|string|null $id): ?string => $id === null ? null : Exam::activityLabelFor($id),
            'created_by' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(User::class, $id),
        ];
    }

    private function activityLogDescription(string $eventName): string
    {
        $studentLabel = $this->student?->user?->name ?? "Student #{$this->student_id}";
        $subjectLabel = self::activityNameLabel(Subject::class, $this->subject_id) ?? "Subject #{$this->subject_id}";

        return match ($eventName) {
            'created' => "Exempted \"{$studentLabel}\" from \"{$subjectLabel}\".",
            'deleted' => "Removed the exemption of \"{$studentLabel}\" from \"{$subjectLabel}\".",
            default => "Updated the exemption of \"{$studentLabel}\" from \"{$subjectLabel}\".",
        };
    }
}
