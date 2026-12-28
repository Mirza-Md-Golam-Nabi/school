<?php

namespace App\Models;

use App\Enums\BatchYear;
use App\Enums\BookedRollAction;
use App\Enums\ClassLevel;
use App\Enums\ClassTeacherSignatureMode;
use App\Enums\MeritRankOrder;
use App\Enums\PromotionRollPolicy;
use App\Enums\PromotionRollScope;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Section;
use App\Support\AcademicSession;
use App\Traits\LogsRelationLabels;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection as SupportCollection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Classes extends Model
{
    use LogsActivity;
    use LogsRelationLabels;
    use SoftDeletes;

    protected $table = 'classes';

    protected $fillable = ['name', 'name_bn', 'level', 'order', 'class_teacher_id', 'marksheet_teacher_signature', 'exam_sheet_teacher_signature', 'class_teacher_can_create_students', 'class_teacher_can_edit_students', 'default_fee_package_id', 'has_section', 'has_group', 'promotion_roll_policy', 'promotion_roll_scope', 'promotion_passed_roll_editable', 'promotion_booked_roll_action', 'promotion_repeat_next_roll', 'batch_year', 'marksheet_settings', 'merit_rank_order', 'is_active'];

    protected $casts = [
        'level' => ClassLevel::class,
        'has_section' => 'boolean',
        'has_group' => 'boolean',
        'promotion_roll_policy' => PromotionRollPolicy::class,
        'promotion_roll_scope' => PromotionRollScope::class,
        'promotion_passed_roll_editable' => 'boolean',
        'promotion_booked_roll_action' => BookedRollAction::class,
        'promotion_repeat_next_roll' => 'boolean',
        'batch_year' => BatchYear::class,
        'marksheet_settings' => 'array',
        'merit_rank_order' => MeritRankOrder::class,
        'is_active' => 'boolean',
        'marksheet_teacher_signature' => ClassTeacherSignatureMode::class,
        'exam_sheet_teacher_signature' => ClassTeacherSignatureMode::class,
        'class_teacher_can_create_students' => 'boolean',
        'class_teacher_can_edit_students' => 'boolean',
    ];

    /**
     * Locale-aware class name - বাংলা locale-এ name_bn (fallback: name), অন্যথায় name।
     */
    public function getDisplayNameAttribute(): string
    {
        if (app()->getLocale() === 'bn' && filled($this->name_bn)) {
            return $this->name_bn;
        }

        return $this->name;
    }

    /**
     * College classes (11–12) run their session from the configured start
     * month (July by default) instead of January.
     */
    public function isCollege(): bool
    {
        return AcademicSession::isCollege($this);
    }

    /**
     * Whether promoting (or repeating) this class's students keeps each
     * student's current roll instead of the Main exam merit rank.
     */
    public function keepsRollOnPromotion(): bool
    {
        return $this->promotion_roll_policy === PromotionRollPolicy::KeepCurrent;
    }

    /**
     * Whether promoting this class's students gives passed students their
     * merit roll and failed students the next free roll, in arrival order.
     */
    public function booksRollsOnPromotion(): bool
    {
        return $this->promotion_roll_policy === PromotionRollPolicy::MeritThenSerial;
    }

    /**
     * The session (start year) that is running for this class today.
     */
    public function currentSessionYear(): int
    {
        return AcademicSession::currentYearFor($this);
    }

    /**
     * The session as shown for this class - "2026" or "2026-27".
     */
    public function sessionLabel(int $year): string
    {
        return AcademicSession::label($year, $this);
    }

    /**
     * Whether this class's students carry a fixed batch session (Class 9-12).
     */
    public function hasBatchSession(): bool
    {
        return $this->batch_year !== null;
    }

    /**
     * The batch whose regular students study this class in an academic year -
     * Class 12 in academic year 2026 is the 2025 (2025-26) batch.
     */
    public function batchSessionForAcademicYear(int $academicYear): int
    {
        return $academicYear - ($this->batch_year?->offset() ?? 0);
    }

    /**
     * The academic year a newly entered student of a batch studies this class
     * in: the batch's regular year, but never before the class's running
     * session - a repeater of an older batch sits with the current students.
     */
    public function academicYearForBatchSession(int $batchSession): int
    {
        return max($batchSession + ($this->batch_year?->offset() ?? 0), $this->currentSessionYear());
    }

    /**
     * Splits the session an admin enters (form or Excel `session_year`) into
     * the stored columns. For Class 9-12 the entered value is the batch
     * session; for other classes it is the academic year. Blank means the
     * class's running session.
     *
     * @return array{session_year: int, batch_session_year: int|null}
     */
    public function sessionColumnsFromEntered(?int $enteredYear): array
    {
        if (! $this->hasBatchSession()) {
            return [
                'session_year' => $enteredYear ?? $this->currentSessionYear(),
                'batch_session_year' => null,
            ];
        }

        $batchSession = $enteredYear ?? $this->batchSessionForAcademicYear($this->currentSessionYear());

        return [
            'session_year' => $this->academicYearForBatchSession($batchSession),
            'batch_session_year' => $batchSession,
        ];
    }

    /**
     * The value shown in the session field (form or Excel) for a student of
     * this class - the batch session for Class 9-12, else the academic year.
     */
    public function enteredSessionFor(StudentProfile $student): ?int
    {
        if (! $this->hasBatchSession() || $student->session_year === null) {
            return $student->session_year;
        }

        return $student->batch_session_year ?? $this->batchSessionForAcademicYear($student->session_year);
    }

    /**
     * Session dropdown options for a student of this class, keyed by the
     * value the admin enters: batch sessions for Class 9-12, academic years
     * otherwise.
     *
     * @return array<int, string>
     */
    public function enteredSessionOptions(): array
    {
        if (! $this->hasBatchSession()) {
            return AcademicSession::optionsFor($this);
        }

        $to = $this->batchSessionForAcademicYear($this->currentSessionYear() + 1);
        $from = min($to, AcademicSession::FIRST_SESSION_YEAR - 2);

        return collect(range($to, $from))
            ->mapWithKeys(fn (int $year): array => [$year => AcademicSession::batchLabel($year)])
            ->all();
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'class_id');
    }

    /**
     * Every class for a dropdown (id => name), in class order.
     *
     * @return SupportCollection<int, string>
     */
    public static function dropdownOptions(): SupportCollection
    {
        return static::query()->orderBy('order')->get()->toBase()->pluck('display_name', 'id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'class_groups', 'class_id', 'group_id')
            ->using(ClassGroup::class)
            ->withPivot('main_optional_count')
            ->withTimestamps();
    }

    /**
     * The result rule this class follows - at most one (a unique class_id on the pivot).
     */
    public function resultRules(): BelongsToMany
    {
        return $this->belongsToMany(ResultRule::class, 'result_rule_classes', 'class_id', 'result_rule_id')->withTimestamps();
    }

    /**
     * The class's default subject merges, copied onto each new exam.
     */
    public function subjectMerges(): HasMany
    {
        return $this->hasMany(SubjectMerge::class, 'class_id');
    }

    /**
     * The class's default subject configs per exam type, copied onto each new exam.
     */
    public function examSubjectTemplates(): HasMany
    {
        return $this->hasMany(ExamSubjectTemplate::class, 'class_id');
    }

    public function studentProfiles(): HasMany
    {
        return $this->hasMany(StudentProfile::class, 'current_class_id');
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'class_id');
    }

    public function classGroupSubjects(): HasMany
    {
        return $this->hasMany(ClassGroupSubject::class, 'class_id');
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'class_group_subject', 'class_id', 'subject_id')
            ->using(ClassGroupSubject::class)
            ->withPivot('id', 'group_id', 'subject_type')
            ->withTimestamps();
    }

    public function teacherSubjects(): HasMany
    {
        return $this->hasMany(TeacherSubject::class, 'class_id');
    }

    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'class_teacher_id');
    }

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class, 'class_id');
    }

    /**
     * The package pre-selected in the fee step of a new admission to this class.
     */
    public function defaultFeePackage(): BelongsTo
    {
        return $this->belongsTo(FeePackage::class, 'default_fee_package_id');
    }

    public function noticeTargets(): MorphMany
    {
        return $this->morphMany(NoticeTarget::class, 'targetable');
    }

    public function subjectsForGroup(?int $groupId): Collection
    {
        return ClassGroupSubject::query()
            ->where('class_id', $this->id)
            ->where(function ($query) use ($groupId) {
                $query->whereNull('group_id');

                if ($groupId !== null) {
                    $query->orWhere('group_id', $groupId);
                }
            })
            ->with('subject')
            ->get();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('class')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." class \"{$this->name}\".");
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'class_teacher_id' => fn (int|string|null $id): ?string => $id === null ? null : TeacherProfile::find($id)?->user?->name,
        ];
    }
}
