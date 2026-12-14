<?php

namespace App\Models;

use App\Enums\AttendanceMarksPlacement;
use App\Enums\ResultComponentSource;
use App\Enums\ResultFullMarksMode;
use App\Enums\ResultRounding;
use Database\Factories\ResultRuleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * How one exam's result is made from several parts: the target exam type
 * (e.g. "Half Yearly") plus its components - each an exam type or the
 * student's attendance, with its share of the result (the target is one of
 * them; all shares add up to 100) and whether it must be passed on its own.
 * Applies to the classes attached to it; a class follows one rule per
 * target exam type (Half Yearly, Yearly, Test... each its own). Nothing in
 * code names an exam - the school names and weighs them all here.
 */
class ResultRule extends Model
{
    /** @use HasFactory<ResultRuleFactory> */
    use HasFactory;

    /**
     * Institute Settings key for the full marks a rule uses when it gives none of its own.
     */
    public const DEFAULT_FULL_MARKS_SETTING = 'result_full_marks';

    public const DEFAULT_FULL_MARKS = 100;

    protected $fillable = [
        'name',
        'target_exam_type_id',
        'full_marks',
        'full_marks_mode',
        'rounding',
        'round_each_component',
        'show_on_marksheet',
        'show_on_tabulation_sheet',
        'show_on_result_report',
    ];

    protected $casts = [
        'full_marks' => 'float',
        'full_marks_mode' => ResultFullMarksMode::class,
        'rounding' => ResultRounding::class,
        'round_each_component' => 'boolean',
        'show_on_marksheet' => 'boolean',
        'show_on_tabulation_sheet' => 'boolean',
        'show_on_result_report' => 'boolean',
    ];

    /**
     * Mirrors the column defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'full_marks_mode' => 'fixed',
        'round_each_component' => false,
        'show_on_marksheet' => true,
        'show_on_tabulation_sheet' => false,
        'show_on_result_report' => false,
    ];

    /**
     * The papers a rule's part breakdown can be shown on, keyed by the
     * `show_on_*` column that switches it.
     *
     * @var list<string>
     */
    public const DOCUMENTS = ['marksheet', 'tabulation_sheet', 'result_report'];

    protected static function booted(): void
    {
        // Before the row goes, while its classes and components can still be read.
        static::deleting(fn (ResultRule $rule) => $rule->logActivity('deleted', old: $rule->activitySummary()));
    }

    /**
     * One activity-log row for a change to the rule with its classes and
     * components (they are saved together, so they are logged together).
     *
     * @param  array<string, mixed>|null  $old
     */
    public function logActivity(string $event, ?array $old = null): void
    {
        $properties = $event === 'deleted'
            ? ['old' => $old]
            : array_filter(['attributes' => $this->unsetRelations()->activitySummary(), 'old' => $old]);

        activity('result_rule')
            ->performedOn($this)
            ->event($event)
            ->withProperties($properties)
            ->log(ucfirst($event)." result rule \"{$this->name}\".");
    }

    /**
     * Why these components cannot make a result, or null when they can:
     * every exam type once, at most one attendance part, shares adding up to
     * exactly 100% (an attendance part on the grand total has no share - it
     * needs its maximum marks instead), and the target exam type among them.
     *
     * @param  array<array-key, array{source?: mixed, exam_type_id?: mixed, weight_percent?: mixed}>  $components
     */
    public static function componentsProblem(array $components, mixed $targetExamTypeId): ?string
    {
        $components = collect($components);
        $isAttendance = fn (array $component): bool => ResultRuleComponent::sourceOf($component) === ResultComponentSource::Attendance;

        $examTypeIds = $components
            ->reject($isAttendance)
            ->pluck('exam_type_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id);

        if ($examTypeIds->duplicates()->isNotEmpty()) {
            return __('The same exam type cannot be added twice.');
        }

        if ($components->filter($isAttendance)->count() > 1) {
            return __('Only one attendance part can be added.');
        }

        $grandTotalAttendance = $components->first(fn (array $component): bool => ResultRuleComponent::isGrandTotalAttendance($component));

        if ($grandTotalAttendance && (float) ($grandTotalAttendance['max_marks'] ?? 0) <= 0) {
            return __('Write the attendance part\'s maximum marks.');
        }

        $total = round($components
            ->reject(fn (array $component): bool => ResultRuleComponent::isGrandTotalAttendance($component))
            ->sum(fn (array $component): float => (float) ($component['weight_percent'] ?? 0)), 2);

        if ($total !== 100.0) {
            return __('All parts together must make 100% - now :total%.', ['total' => $total + 0]);
        }

        if (filled($targetExamTypeId) && ! $examTypeIds->contains((int) $targetExamTypeId)) {
            return __('The exam whose result this rule makes must also be one of its parts.');
        }

        return null;
    }

    /**
     * Names of the given classes that another rule already covers for the
     * same exam - a class follows one rule per exam type.
     *
     * @param  array<array-key, mixed>  $classIds
     * @return Collection<int, string>
     */
    public static function classesTakenByOtherRules(array $classIds, mixed $targetExamTypeId, ?int $exceptRuleId = null): Collection
    {
        if (blank($targetExamTypeId)) {
            return collect();
        }

        return Classes::whereIn('id', $classIds)
            ->whereHas('resultRules', fn (Builder $rules) => $rules
                ->where('target_exam_type_id', (int) $targetExamTypeId)
                ->when($exceptRuleId, fn (Builder $rules) => $rules->whereKeyNot($exceptRuleId)))
            ->pluck('name');
    }

    public function targetExamType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class, 'target_exam_type_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(ResultRuleComponent::class)->orderBy('sort_order');
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classes::class, 'result_rule_classes', 'result_rule_id', 'class_id')->withTimestamps();
    }

    /**
     * The rule that builds this exam's result: one attached to the exam's
     * class whose target is the exam's type. Exams of any other type keep
     * their own marks.
     */
    public static function forExam(Exam $exam): ?self
    {
        return self::forClass($exam->class_id)
            ->where('target_exam_type_id', $exam->exam_type_id)
            ->first();
    }

    /**
     * The rules of a class whose result an exam of this type feeds (it is a
     * part of them but not their own exam) - e.g. a Tutorial feeding both the
     * Half Yearly and the Yearly rules.
     *
     * @return EloquentCollection<int, self>
     */
    public static function fedByExamType(int $classId, int $examTypeId): EloquentCollection
    {
        return self::forClass($classId)
            ->where('target_exam_type_id', '!=', $examTypeId)
            ->whereHas('components', fn (Builder $components) => $components->where('exam_type_id', $examTypeId))
            ->with('targetExamType')
            ->get();
    }

    /**
     * Whether one of the rule's parts is the student's attendance.
     */
    public function hasAttendanceComponent(): bool
    {
        return $this->components->contains(fn (ResultRuleComponent $component): bool => $component->isAttendance());
    }

    /**
     * Whether the rule's attendance part is worked out from the days present
     * (and so needs the dates whose attendance counts).
     */
    public function hasCalculatedAttendanceComponent(): bool
    {
        return $this->components->contains(fn (ResultRuleComponent $component): bool => $component->isAttendance()
            && ! $component->resolvedAttendanceInput()->isManual());
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForClass(Builder $query, int $classId): Builder
    {
        return $query->whereHas('classes', fn (Builder $classes) => $classes->where('classes.id', $classId));
    }

    public function resolvedFullMarksMode(): ResultFullMarksMode
    {
        return $this->full_marks_mode ?? ResultFullMarksMode::Fixed;
    }

    public function resolvedFullMarks(): float
    {
        return (float) ($this->full_marks ?: SchoolSetting::get(self::DEFAULT_FULL_MARKS_SETTING, self::DEFAULT_FULL_MARKS));
    }

    /**
     * Everything the result calculation needs from this rule, frozen as
     * plain data - kept on the exam (`result_rule_snapshot`), so a published
     * result never changes when the rule or an exam type's count method
     * is edited later.
     *
     * @return array{rule_id: int, name: string, full_marks: float, full_marks_mode: string, rounding: string, round_each_component: bool, target_exam_type_id: int, display: array<string, bool>, components: list<array<string, mixed>>}
     */
    public function snapshot(): array
    {
        $this->loadMissing('components.examType.examTypeConfig');

        $fullMarks = $this->resolvedFullMarks();

        return [
            'rule_id' => $this->id,
            'name' => $this->name,
            'full_marks' => $fullMarks,
            // subject: every result is out of its subject's own Total Marks in
            // the exam; full_marks is then only what steps and hand-written
            // attendance numbers are written for.
            'full_marks_mode' => $this->resolvedFullMarksMode()->value,
            'rounding' => ($this->rounding ?? ResultRounding::Decimal)->value,
            'round_each_component' => (bool) $this->round_each_component,
            'target_exam_type_id' => $this->target_exam_type_id,
            'display' => $this->displaySettings(),
            'components' => $this->components->map(function (ResultRuleComponent $component) use ($fullMarks): array {
                $partMarks = $component->partMarks($fullMarks);

                return [
                    'source' => $component->source->value,
                    'exam_type_id' => $component->exam_type_id,
                    'name' => $component->displayName(),
                    'weight_percent' => (float) $component->weight_percent,
                    'must_pass' => (bool) $component->must_pass,
                    'count_method' => $component->resolvedCountMethod()->value,
                    'best_n_count' => $component->resolvedBestNCount(),
                    'attendance_method' => $component->attendance_method?->value,
                    'attendance_input' => $component->isAttendance() ? $component->resolvedAttendanceInput()->value : null,
                    'attendance_placement' => $component->isAttendance() ? ($component->attendance_placement ?? AttendanceMarksPlacement::EachSubject)->value : null,
                    'max_marks' => $component->addsToGrandTotal() ? (float) $component->max_marks : null,
                    // The common Institute Settings steps are copied in, scaled to the
                    // part's marks, so a published result keeps them.
                    'attendance_slabs' => $component->resolvedAttendanceSlabs($partMarks),
                    'uses_common_attendance_steps' => $component->usesCommonAttendanceSteps(),
                    'count_late_as_present' => (bool) $component->count_late_as_present,
                    'count_leave_as_present' => (bool) $component->count_leave_as_present,
                    'pass_marks' => $component->resolvedPassMarks($partMarks),
                ];
            })->values()->all(),
        ];
    }

    /**
     * The marks of this rule's attendance part when it uses the common
     * Institute Settings steps, else null.
     */
    public function commonAttendancePartMarks(): ?float
    {
        $part = $this->components->first(fn (ResultRuleComponent $component): bool => $component->usesCommonAttendanceSteps());

        return $part ? round($part->partMarks($this->resolvedFullMarks()), 2) : null;
    }

    /**
     * Which papers show the result's part-by-part marks.
     *
     * @return array<string, bool>
     */
    public function displaySettings(): array
    {
        return collect(self::DOCUMENTS)
            ->mapWithKeys(fn (string $document): array => [$document => (bool) $this->{"show_on_{$document}"}])
            ->all();
    }

    /**
     * "1st Semester 25% + 2nd Semester 25% + Final 50%" - how the result is made, in one line.
     */
    public function componentsSummary(): string
    {
        $this->loadMissing('components.examType');

        return $this->components
            ->map(fn (ResultRuleComponent $component): string => $component->addsToGrandTotal()
                ? __(':part +:marks marks to the grand total', ['part' => __($component->displayName()), 'marks' => (float) $component->max_marks + 0])
                : __($component->displayName()).' '.((float) $component->weight_percent + 0).'%')
            ->implode(' + ');
    }

    /**
     * What the activity log keeps of the rule - its classes and components by name.
     *
     * @return array<string, mixed>
     */
    public function activitySummary(): array
    {
        $this->loadMissing('targetExamType', 'classes', 'components.examType');

        return [
            'name' => $this->name,
            'target_exam_type_id' => $this->target_exam_type_id,
            'target_exam_type_id_label' => $this->targetExamType?->name,
            'full_marks' => $this->full_marks,
            'full_marks_mode' => $this->resolvedFullMarksMode()->value,
            'rounding' => $this->rounding?->value,
            'round_each_component' => (bool) $this->round_each_component,
            'display' => $this->displaySettings(),
            'class_id' => $this->classes->pluck('id')->all(),
            'class_id_label' => $this->classes->pluck('name')->all(),
            'components' => $this->components
                ->map(fn (ResultRuleComponent $component): string => ($component->addsToGrandTotal()
                    ? "{$component->displayName()} +{$component->max_marks} to the grand total"
                    : "{$component->displayName()} {$component->weight_percent}%").($component->must_pass ? ' (must pass)' : ''))
                ->all(),
        ];
    }
}
