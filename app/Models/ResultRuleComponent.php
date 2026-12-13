<?php

namespace App\Models;

use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceMarksPlacement;
use App\Enums\CountMethod;
use App\Enums\ResultComponentSource;
use App\Support\CommonAttendanceSteps;
use Database\Factories\ResultRuleComponentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One part of a ResultRule: an exam type or the student's attendance, its
 * share of the result (%), and whether a student must pass it on its own.
 *
 * An exam part may average all its exams or only the best few (null = the
 * exam type's own count method). An attendance part turns the share of days
 * present into marks - in proportion or by a step table (its own, or the
 * common one in Institute Settings) - with Late and Leave counted as present
 * where the admin ticks them; or takes marks written by hand
 * (StudentAttendanceMark), one number for every subject or one per subject.
 * An attendance part either takes a share of every subject, or - placed on
 * the grand total - adds its marks (out of max_marks) to the student's
 * total once, with no share and nothing in a subject's grade or the GPA.
 */
class ResultRuleComponent extends Model
{
    /** @use HasFactory<ResultRuleComponentFactory> */
    use HasFactory;

    protected $fillable = [
        'result_rule_id',
        'source',
        'exam_type_id',
        'weight_percent',
        'must_pass',
        'count_method',
        'best_n_count',
        'attendance_method',
        'attendance_input',
        'attendance_placement',
        'max_marks',
        'attendance_slabs',
        'use_common_attendance_steps',
        'count_late_as_present',
        'count_leave_as_present',
        'pass_marks',
        'sort_order',
    ];

    protected $casts = [
        'source' => ResultComponentSource::class,
        'weight_percent' => 'float',
        'must_pass' => 'boolean',
        'count_method' => CountMethod::class,
        'best_n_count' => 'integer',
        'attendance_method' => AttendanceMarksMethod::class,
        'attendance_input' => AttendanceMarksInput::class,
        'attendance_placement' => AttendanceMarksPlacement::class,
        'max_marks' => 'float',
        'attendance_slabs' => 'array',
        'use_common_attendance_steps' => 'boolean',
        'count_late_as_present' => 'boolean',
        'count_leave_as_present' => 'boolean',
        'pass_marks' => 'float',
        'sort_order' => 'integer',
    ];

    /**
     * Mirrors the column defaults, so a part made in code is an exam part.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => 'exam',
        'attendance_input' => 'calculated',
        'attendance_placement' => 'each_subject',
        'use_common_attendance_steps' => false,
        'count_late_as_present' => true,
        'count_leave_as_present' => false,
    ];

    public function resultRule(): BelongsTo
    {
        return $this->belongsTo(ResultRule::class);
    }

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    /**
     * The source of a part as the rule form holds it (enum, string or
     * missing - an exam part).
     *
     * @param  array<string, mixed>  $component
     */
    public static function sourceOf(array $component): ResultComponentSource
    {
        $source = $component['source'] ?? null;

        return $source instanceof ResultComponentSource
            ? $source
            : (ResultComponentSource::tryFrom((string) $source) ?? ResultComponentSource::Exam);
    }

    /**
     * A part from the rule form as it is saved: an exam part keeps nothing of
     * attendance, an attendance part no exam type or count method.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeFormData(array $data): array
    {
        $source = self::sourceOf($data);
        $data['source'] = $source->value;

        if ($source === ResultComponentSource::Attendance) {
            $placement = self::attendancePlacementOf($data);
            $data['attendance_placement'] = $placement->value;

            // On the grand total the part has no share - only its own maximum
            // marks - and one number for the student, never one per subject.
            if ($placement->isGrandTotal()) {
                $data['weight_percent'] = 0;

                if (self::attendanceInputOf($data) === AttendanceMarksInput::ManualPerSubject) {
                    $data['attendance_input'] = AttendanceMarksInput::ManualForAll->value;
                }
            } else {
                $data['max_marks'] = null;
            }

            $input = self::attendanceInputOf($data);

            // Marks written by hand: nothing of how days become marks is used.
            if ($input->isManual()) {
                return [
                    ...$data,
                    'exam_type_id' => null,
                    'count_method' => null,
                    'best_n_count' => null,
                    'attendance_input' => $input->value,
                    'attendance_method' => AttendanceMarksMethod::Proportional->value,
                    'attendance_slabs' => null,
                    'use_common_attendance_steps' => false,
                    'count_late_as_present' => true,
                    'count_leave_as_present' => false,
                    'pass_marks' => ($data['must_pass'] ?? false) ? ($data['pass_marks'] ?? null) : null,
                ];
            }

            $isSlab = ($data['attendance_method'] ?? null) instanceof AttendanceMarksMethod
                ? $data['attendance_method'] === AttendanceMarksMethod::Slab
                : ($data['attendance_method'] ?? null) === AttendanceMarksMethod::Slab->value;
            $usesCommonSteps = $isSlab && (bool) ($data['use_common_attendance_steps'] ?? false);

            return [
                ...$data,
                'exam_type_id' => null,
                'count_method' => null,
                'best_n_count' => null,
                'attendance_input' => $input->value,
                'attendance_method' => $data['attendance_method'] ?? AttendanceMarksMethod::Proportional->value,
                'attendance_slabs' => $isSlab && ! $usesCommonSteps ? array_values($data['attendance_slabs'] ?? []) : null,
                'use_common_attendance_steps' => $usesCommonSteps,
                'count_late_as_present' => (bool) ($data['count_late_as_present'] ?? false),
                'count_leave_as_present' => (bool) ($data['count_leave_as_present'] ?? false),
                'pass_marks' => ($data['must_pass'] ?? false) && ! $usesCommonSteps ? ($data['pass_marks'] ?? null) : null,
            ];
        }

        $countMethod = $data['count_method'] ?? null;
        $isBestN = $countMethod instanceof CountMethod ? $countMethod === CountMethod::BestN : $countMethod === CountMethod::BestN->value;

        return [
            ...$data,
            'count_method' => filled($countMethod) ? $countMethod : null,
            'best_n_count' => $isBestN ? ($data['best_n_count'] ?? null) : null,
            'attendance_method' => null,
            'attendance_input' => AttendanceMarksInput::Calculated->value,
            'attendance_placement' => AttendanceMarksPlacement::EachSubject->value,
            'max_marks' => null,
            'attendance_slabs' => null,
            'use_common_attendance_steps' => false,
            'count_late_as_present' => true,
            'count_leave_as_present' => false,
            'pass_marks' => null,
        ];
    }

    /**
     * Where an attendance part as the rule form holds it adds its marks
     * (enum, string or missing - a share of every subject).
     *
     * @param  array<string, mixed>  $component
     */
    public static function attendancePlacementOf(array $component): AttendanceMarksPlacement
    {
        $placement = $component['attendance_placement'] ?? null;

        return $placement instanceof AttendanceMarksPlacement
            ? $placement
            : (AttendanceMarksPlacement::tryFrom((string) $placement) ?? AttendanceMarksPlacement::EachSubject);
    }

    /**
     * Whether a part as the rule form holds it is an attendance part added
     * to the grand total only - it has no share of the 100%.
     *
     * @param  array<string, mixed>  $component
     */
    public static function isGrandTotalAttendance(array $component): bool
    {
        return self::sourceOf($component) === ResultComponentSource::Attendance
            && self::attendancePlacementOf($component)->isGrandTotal();
    }

    /**
     * Where an attendance part as the rule form holds it gets its marks
     * (enum, string or missing - worked out from the days present).
     *
     * @param  array<string, mixed>  $component
     */
    public static function attendanceInputOf(array $component): AttendanceMarksInput
    {
        $input = $component['attendance_input'] ?? null;

        return $input instanceof AttendanceMarksInput
            ? $input
            : (AttendanceMarksInput::tryFrom((string) $input) ?? AttendanceMarksInput::Calculated);
    }

    public function isAttendance(): bool
    {
        return $this->source === ResultComponentSource::Attendance;
    }

    /**
     * Whether this is an attendance part added to the grand total only.
     */
    public function addsToGrandTotal(): bool
    {
        return $this->isAttendance() && ($this->attendance_placement ?? AttendanceMarksPlacement::EachSubject)->isGrandTotal();
    }

    /**
     * The marks this part is worth: its own maximum on the grand total,
     * else its share of the rule's full marks.
     */
    public function partMarks(float $ruleFullMarks): float
    {
        return $this->addsToGrandTotal()
            ? (float) $this->max_marks
            : (float) $this->weight_percent / 100 * $ruleFullMarks;
    }

    /**
     * Whether this attendance part takes its steps and pass marks from
     * Institute Settings rather than its own table.
     */
    public function usesCommonAttendanceSteps(): bool
    {
        return $this->isAttendance()
            && ! $this->resolvedAttendanceInput()->isManual()
            && $this->attendance_method === AttendanceMarksMethod::Slab
            && $this->use_common_attendance_steps;
    }

    /**
     * Where this attendance part gets its marks.
     */
    public function resolvedAttendanceInput(): AttendanceMarksInput
    {
        return $this->attendance_input ?? AttendanceMarksInput::Calculated;
    }

    /**
     * The step table the result is made with, for a part worth $partMarks.
     *
     * @return list<array{min_percent: mixed, marks: mixed}>
     */
    public function resolvedAttendanceSlabs(float $partMarks): array
    {
        return $this->usesCommonAttendanceSteps()
            ? CommonAttendanceSteps::stepsFor($partMarks)
            : array_values($this->attendance_slabs ?? []);
    }

    public function resolvedPassMarks(float $partMarks): ?float
    {
        if ($this->usesCommonAttendanceSteps()) {
            return $this->must_pass ? CommonAttendanceSteps::passMarksFor($partMarks) : null;
        }

        return $this->pass_marks;
    }

    /**
     * The part's name on the rule's summary and the result's breakdown.
     */
    public function displayName(): string
    {
        return $this->isAttendance()
            ? 'Attendance'
            : ($this->examType?->name ?? "Exam type #{$this->exam_type_id}");
    }

    /**
     * How the part's exams are counted: its own choice, else the exam type's.
     */
    public function resolvedCountMethod(): CountMethod
    {
        return $this->count_method ?? $this->examType?->examTypeConfig?->count_method ?? CountMethod::All;
    }

    public function resolvedBestNCount(): ?int
    {
        return $this->count_method !== null
            ? $this->best_n_count
            : $this->examType?->examTypeConfig?->best_n_count;
    }
}
