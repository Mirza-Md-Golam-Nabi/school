<?php

namespace App\Models;

use App\Enums\JointPassParts;
use App\Traits\LogsRelationLabels;
use App\Traits\OrdersBySubject;
use Database\Factories\ExamSubjectTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A class's default subject config for one exam type (e.g. Class 9 → Half
 * Yearly → Bangla: written 70 / pass 23, MCQ 30 / pass 10). Copied onto an
 * exam of that class and type when the exam is created, and again only when
 * "Apply Class Default" is pressed on the exam - changing it here never
 * reaches an exam by itself.
 */
class ExamSubjectTemplate extends Model
{
    /** @use HasFactory<ExamSubjectTemplateFactory> */
    use HasFactory;

    use LogsActivity;
    use LogsRelationLabels;
    use OrdersBySubject;

    /**
     * The marks settings an exam takes from the default (everything but
     * which class, exam type and subject it is for).
     */
    public const MARKS_ATTRIBUTES = [
        'subject_name',
        'subject_name_bn',
        'mcq_total',
        'mcq_pass_mark',
        'written_total',
        'written_pass_mark',
        'practical_total',
        'practical_pass_mark',
        'total_marks',
        'pass_mark',
        'check_mcq_pass',
        'check_written_pass',
        'check_practical_pass',
        'check_joint_pass',
        'joint_pass_parts',
        'joint_pass_mark',
        'contributes_to_target',
    ];

    protected $fillable = [
        'class_id',
        'exam_type_id',
        'subject_id',
        ...self::MARKS_ATTRIBUTES,
    ];

    protected $casts = [
        'check_mcq_pass' => 'boolean',
        'check_written_pass' => 'boolean',
        'check_practical_pass' => 'boolean',
        'check_joint_pass' => 'boolean',
        'joint_pass_parts' => JointPassParts::class,
        'contributes_to_target' => 'boolean',
    ];

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * The marks settings to copy onto an exam's subject config.
     *
     * @return array<string, mixed>
     */
    public function marksSettings(): array
    {
        return $this->only(self::MARKS_ATTRIBUTES);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('exam_subject_template')
            ->setDescriptionForEvent(function (string $eventName): string {
                $subjectLabel = self::activityNameLabel(Subject::class, $this->subject_id) ?? "Subject #{$this->subject_id}";
                $examTypeLabel = self::activityNameLabel(ExamType::class, $this->exam_type_id) ?? "Exam type #{$this->exam_type_id}";
                $classLabel = self::activityNameLabel(Classes::class, $this->class_id) ?? "Class #{$this->class_id}";

                return ucfirst($eventName)." default subject config for \"{$subjectLabel}\" in \"{$examTypeLabel}\" of \"{$classLabel}\".";
            });
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'class_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Classes::class, $id),
            'exam_type_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(ExamType::class, $id),
            'subject_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Subject::class, $id),
        ];
    }
}
