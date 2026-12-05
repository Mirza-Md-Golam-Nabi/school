<?php

namespace App\Models;

use App\Enums\ClassLevel;
use App\Enums\PromotionRollPolicy;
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
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Classes extends Model
{
    use LogsActivity;
    use LogsRelationLabels;
    use SoftDeletes;

    protected $table = 'classes';

    protected $fillable = ['name', 'name_bn', 'level', 'order', 'class_teacher_id', 'has_section', 'has_group', 'promotion_roll_policy', 'is_active'];

    protected $casts = [
        'level' => ClassLevel::class,
        'has_section' => 'boolean',
        'has_group' => 'boolean',
        'promotion_roll_policy' => PromotionRollPolicy::class,
        'is_active' => 'boolean',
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

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'class_id');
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
