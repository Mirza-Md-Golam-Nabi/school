<?php

namespace App\Models;

use App\Enums\ClassLevel;
use App\Enums\ExamConfigType;
use App\Enums\ExamNotificationChannel;
use App\Enums\ExamNotificationKind;
use App\Enums\SubjectType;
use App\Models\StudentMeritRanking;
use App\Support\AcademicSession;
use App\Support\BengaliNumber;
use App\Traits\HasAcademicSession;
use App\Traits\LogsRelationLabels;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Exam extends Model
{
    use HasAcademicSession;
    use LogsActivity;
    use LogsRelationLabels;
    use SoftDeletes;

    /**
     * The most rows a two-column admit card routine has in a column before
     * it is split into three columns.
     */
    public const ADMIT_CARD_ROUTINE_ROWS_PER_COLUMN = 8;

    /**
     * School setting: whether "Result Published: ..." prints on marksheets,
     * tabulation sheets, exam result reports and the marksheet verify page.
     */
    public const SHOW_RESULT_PUBLISHED_DATE_SETTING = 'show_result_published_date';

    /**
     * @var Collection<int, Collection<int, ClassGroupSubject>>|null
     */
    private ?Collection $syllabusRecordsBySubject = null;

    protected $fillable = [
        'exam_type_id',
        'class_id',
        'session_year',
        'start_date',
        'end_date',
        'is_published',
        'scheduled_publish_at',
        'scheduled_publish_handled_for',
        'scheduled_publish_blocked_for',
        'result_published_on',
        'subject_marks_channels',
        'result_channels',
        'notify_result_on_publish',
        'has_custom_subject_merges',
        'result_rule_snapshot',
        'result_source_exam_ids',
        'combined_marks_entry',
        'attendance_from',
        'attendance_to',
    ];

    protected $attributes = [
        'notify_result_on_publish' => true,
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'is_published' => 'boolean',
        'scheduled_publish_at' => 'datetime',
        'scheduled_publish_handled_for' => 'datetime',
        'scheduled_publish_blocked_for' => 'datetime',
        'result_published_on' => 'date:Y-m-d',
        'subject_marks_channels' => 'array',
        'result_channels' => 'array',
        'notify_result_on_publish' => 'boolean',
        'has_custom_subject_merges' => 'boolean',
        'session_year' => 'integer',
        'result_rule_snapshot' => 'array',
        'result_source_exam_ids' => 'array',
        'combined_marks_entry' => 'boolean',
        'attendance_from' => 'date:Y-m-d',
        'attendance_to' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        // Published by hand without a date: the day it happened. A date the
        // admin gave beforehand (marksheets may be printed with it) is kept.
        static::saving(function (Exam $exam): void {
            if ($exam->is_published && $exam->isDirty('is_published') && $exam->result_published_on === null) {
                $exam->result_published_on = now()->toDateString();
            }
        });

        static::deleting(function (Exam $exam): void {
            $exam->subjectConfigs()->delete();
        });

        static::restoring(function (Exam $exam): void {
            $exam->subjectConfigs()->withTrashed()->restore();
        });
    }

    /**
     * The current session's exams, plus an earlier session's exam that ran
     * into the current session and is not published yet - an SSC test of
     * session 2026 running Dec-Mar stays on the dashboards through January
     * to March until its result is out.
     */
    public function scopeInCurrentSessionOrCarriedOver(Builder $query): void
    {
        $schoolSessionStart = AcademicSession::periodFor(AcademicSession::currentYearFor())['start']->toDateString();
        $collegeSessionStart = AcademicSession::periodFor(AcademicSession::currentYearFor(ClassLevel::College), ClassLevel::College)['start']->toDateString();

        $collegeClassIds = Classes::withTrashed()
            ->select('id')
            ->where('level', ClassLevel::College);

        $query->where(fn (Builder $query) => $query
            ->inCurrentSession()
            ->orWhere(fn (Builder $query) => $query
                ->where('is_published', false)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query
                        ->whereIn('class_id', $collegeClassIds)
                        ->where('end_date', '>=', $collegeSessionStart))
                    ->orWhere(fn (Builder $query) => $query
                        ->whereNotIn('class_id', $collegeClassIds)
                        ->where('end_date', '>=', $schoolSessionStart)))));
    }

    /**
     * The Main exam (Academic History, Promotion) of a class in a session.
     */
    public function scopeMainOf(Builder $query, int $classId, int $sessionYear): void
    {
        $query->where('class_id', $classId)
            ->where('session_year', $sessionYear)
            ->whereHas('examType.examTypeConfig', fn (Builder $query) => $query->where('type', ExamConfigType::Main));
    }

    /**
     * Whether this exam's result-rule parts (Tutorial / Half Yearly /
     * Attendance...) are shown on a paper - "marksheet", "tabulation_sheet"
     * or "result_report" - as the exam's rule says today; a rule since
     * removed by the copy the result was calculated with.
     */
    public function showsResultBreakdownOn(string $document): bool
    {
        $rule = ResultRule::forExam($this);

        if ($rule) {
            return (bool) $rule->{"show_on_{$document}"};
        }

        return (bool) ($this->result_rule_snapshot['display'][$document] ?? $document === 'marksheet');
    }

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function subjectConfigs(): HasMany
    {
        return $this->hasMany(ExamSubjectConfig::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class);
    }

    /**
     * Subjects counted as one in this exam's result (e.g. Bangla 1st + 2nd paper).
     * They follow the class's default merges until changed on the exam
     * itself (`has_custom_subject_merges`).
     */
    public function subjectMerges(): HasMany
    {
        return $this->hasMany(ExamSubjectMerge::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(StudentResult::class);
    }

    public function meritRankings(): HasMany
    {
        return $this->hasMany(StudentMeritRanking::class);
    }

    public function marksheets(): HasMany
    {
        return $this->hasMany(Marksheet::class);
    }

    public function notificationBatches(): HasMany
    {
        return $this->hasMany(ExamNotificationBatch::class);
    }

    /**
     * The channels this exam's subject marks go out through - push only
     * until the admin chooses otherwise.
     *
     * @return list<ExamNotificationChannel>
     */
    public function subjectMarksChannels(): array
    {
        return $this->subject_marks_channels === null
            ? [ExamNotificationChannel::Push]
            : ExamNotificationChannel::listFrom($this->subject_marks_channels);
    }

    /**
     * The channels this exam's complete result goes out through - push and
     * SMS until the admin chooses otherwise.
     *
     * @return list<ExamNotificationChannel>
     */
    public function resultChannels(): array
    {
        return $this->result_channels === null
            ? [ExamNotificationChannel::Push, ExamNotificationChannel::Sms]
            : ExamNotificationChannel::listFrom($this->result_channels);
    }

    /**
     * @return list<ExamNotificationChannel>
     */
    public function channelsFor(ExamNotificationKind $kind): array
    {
        return $kind === ExamNotificationKind::SubjectMarks ? $this->subjectMarksChannels() : $this->resultChannels();
    }

    /**
     * A subject's name on this exam's papers - the name written for this
     * exam in its subject config, else the subject's own name.
     */
    public function subjectDisplayName(?Subject $subject): string
    {
        if (! $subject) {
            return '-';
        }

        return $this->subjectConfigs->firstWhere('subject_id', $subject->id)?->subjectDisplayName($subject)
            ?? $subject->display_name;
    }

    /**
     * The exam routine as an admit card prints it: in date order, numbered,
     * split into two columns - the first half (rounded up) on the left, so
     * 7 subjects are 4 + 3. Past ADMIT_CARD_ROUTINE_ROWS_PER_COLUMN rows a
     * column, it is split into three (22 subjects are 8 + 7 + 7), so the card
     * stays short enough for two of them on one A4 page.
     *
     * Dates and subject names follow the current locale, so in বাংলা the
     * month, the digits and the subject (name_bn) are Bengali.
     *
     * Given a student, only the subjects that student takes are listed (see
     * studentTakesScheduledSubject()), so a Science student's card has no
     * Accounting and an optional subject shows only for those who chose it.
     *
     * @return list<list<array{serial: int, date: ?string, subject: string}>>
     */
    public function admitCardRoutineColumns(?StudentProfile $student = null): array
    {
        // Callers eager-load the schedules already in routine order
        // (ExamSchedule::inExamDateOrder()); load them that way if they didn't.
        $this->loadMissing(['schedules' => fn ($query) => $query->inExamDateOrder()->with('subject')]);

        $rows = $this->schedules
            ->filter(fn (ExamSchedule $schedule): bool => $this->studentTakesScheduledSubject($student, $schedule->subject_id))
            ->values()
            ->map(fn (ExamSchedule $schedule, int $index): array => [
                'serial' => $index + 1,
                'date' => $schedule->exam_date ? BengaliNumber::localize($schedule->exam_date->translatedFormat('d M Y')) : null,
                'subject' => $this->subjectDisplayName($schedule->subject),
            ]);

        $columnCount = $rows->count() > 2 * self::ADMIT_CARD_ROUTINE_ROWS_PER_COLUMN ? 3 : 2;
        $rowsPerColumn = intdiv($rows->count(), $columnCount);
        $longerColumns = $rows->count() % $columnCount;

        // The first columns take one row more each, so 7 rows are 4 + 3 and 22 are 8 + 7 + 7.
        return collect(range(0, $columnCount - 1))
            ->map(fn (int $column): array => $rows
                ->slice($column * $rowsPerColumn + min($column, $longerColumns), $rowsPerColumn + ($column < $longerColumns ? 1 : 0))
                ->values()
                ->all())
            ->all();
    }

    /**
     * Whether a student sits this exam's paper in a subject, by the class
     * syllabus (class_group_subjects): a row for the student's group wins over
     * an "All Groups" row; a compulsory subject is taken by everyone it
     * applies to, an optional one only by students who chose it.
     *
     * A subject the syllabus does not list - or no student at all (the design
     * sample) - is kept, so a routine never loses a paper by a missing setup.
     */
    public function studentTakesScheduledSubject(?StudentProfile $student, int|string|null $subjectId): bool
    {
        if (! $student?->exists || $subjectId === null || ! $this->class_id) {
            return true;
        }

        $records = $this->syllabusRecordsBySubject()->get((int) $subjectId);

        if ($records === null || $records->isEmpty()) {
            return true;
        }

        $groupId = $student->current_group_id ? (int) $student->current_group_id : null;

        $record = $records->first(fn (ClassGroupSubject $record): bool => $record->group_id !== null && (int) $record->group_id === $groupId)
            ?? $records->first(fn (ClassGroupSubject $record): bool => $record->group_id === null);

        if (! $record) {
            return false;
        }

        if ($record->subject_type === SubjectType::Compulsory) {
            return true;
        }

        // A paper's optional choice is stored against its main subject, the
        // subject_id its syllabus record carries.
        $student->loadMissing('optionalSubjects');

        return $student->optionalSubjects->contains(fn (StudentOptionalSubject $choice): bool => (int) $choice->subject_id === (int) $record->subject_id
            && (int) $choice->class_id === (int) $this->class_id);
    }

    /**
     * The class syllabus by subject, read once per exam instance - the class
     * sheet renders every student's card from the same eager-loaded exam.
     *
     * @return Collection<int, Collection<int, ClassGroupSubject>>
     */
    private function syllabusRecordsBySubject(): Collection
    {
        return $this->syllabusRecordsBySubject ??= ClassGroupSubject::recordsBySubjectForClass((int) $this->class_id);
    }

    /**
     * Whether the result publish date prints on the result documents.
     */
    public static function showsResultPublishedDate(): bool
    {
        return (bool) SchoolSetting::get(self::SHOW_RESULT_PUBLISHED_DATE_SETTING, '1');
    }

    /**
     * The result publish date as the result documents print it, "23 December
     * 2026" (in Bengali under the 'bn' locale): the exam's date, else - while
     * unpublished, since marksheets are printed before the result goes out -
     * its scheduled publish date. Null without either, or with the school
     * setting off.
     */
    public function resultPublishedDate(): ?string
    {
        if (! self::showsResultPublishedDate()) {
            return null;
        }

        $date = $this->result_published_on
            ?? ($this->is_published ? null : $this->effectiveScheduledPublishAt());

        return $date === null ? null : BengaliNumber::localize($date->translatedFormat('j F Y'));
    }

    /**
     * "Result Published: 23 December 2026" for the result documents, or null
     * when resultPublishedDate() is.
     */
    public function resultPublishedLabel(): ?string
    {
        $date = $this->resultPublishedDate();

        return $date === null ? null : __('Result Published').': '.$date;
    }

    /**
     * The exam type's and session's common publish time, which this exam
     * follows unless it has its own (`scheduled_publish_at`).
     */
    public function commonResultPublishSchedule(): ?ResultPublishSchedule
    {
        return ResultPublishSchedule::query()
            ->where('exam_type_id', $this->exam_type_id)
            ->where('session_year', $this->session_year)
            ->first();
    }

    /**
     * When the result publishes on its own: the exam's own time, else the
     * common one - unless the exam was created after the common time passed
     * (a schedule only covers the exams there were when it ran).
     */
    public function effectiveScheduledPublishAt(?ResultPublishSchedule $commonSchedule = null): ?CarbonInterface
    {
        if ($this->scheduled_publish_at !== null) {
            return $this->scheduled_publish_at;
        }

        $commonSchedule ??= $this->commonResultPublishSchedule();

        if ($commonSchedule === null) {
            return null;
        }

        if ($this->created_at !== null && $this->created_at->gt($commonSchedule->publish_at)) {
            return null;
        }

        return $commonSchedule->publish_at;
    }

    /**
     * Whether the scheduler held this result back at its current publish
     * time because marks were still missing. A new time clears it.
     */
    public function isScheduledPublishBlocked(?ResultPublishSchedule $commonSchedule = null): bool
    {
        if ($this->is_published || $this->scheduled_publish_blocked_for === null) {
            return false;
        }

        $publishAt = $this->effectiveScheduledPublishAt($commonSchedule);

        return $publishAt !== null && $this->scheduled_publish_blocked_for->eq($publishAt);
    }

    public function displayLabel(): string
    {
        return "{$this->examType?->name} - {$this->class?->name} ({$this->session_label})";
    }

    /**
     * displayLabel() of an exam (trashed included), resolved once per request
     * for the activity log.
     */
    public static function activityLabelFor(int|string|null $examId): ?string
    {
        if ($examId === null) {
            return null;
        }

        return self::cachedActivityLabel(
            "exam_label|{$examId}",
            fn (): ?string => self::withTrashed()->with(['examType', 'class'])->find($examId)?->displayLabel(),
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            // A copy of the result rule, saved by the result calculation - not an edit.
            ->logExcept(['result_rule_snapshot', 'has_custom_subject_merges', 'scheduled_publish_handled_for', 'scheduled_publish_blocked_for'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('exam')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." exam \"{$this->displayLabel()}\".");
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'exam_type_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(ExamType::class, $id),
            'class_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Classes::class, $id),
        ];
    }
}
