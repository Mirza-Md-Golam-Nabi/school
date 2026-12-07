<?php

namespace App\Actions\ExamNotifications;

use App\Actions\ResolveSubjectOutcome;
use App\Actions\Sms\Concerns\BuildsStudentSms;
use App\Enums\SmsEvent;
use App\Enums\SmsLanguage;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\GradeScale;
use App\Models\SmsSetting;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Support\ExamNotifications\ExamNotificationMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ComposeExamSubjectMarksMessagesAction
{
    use BuildsStudentSms;

    public function __construct(private readonly ResolveSubjectOutcome $resolveSubjectOutcome) {}

    /**
     * One message per active student carrying their marks in every chosen
     * subject (in the Subjects page order). A subject the student has no
     * marks entered for yet is left out of their message; a student with no
     * marks in any chosen subject gets nothing. When the SMS template uses a
     * per-subject placeholder ({subject_code}, {mcq}, ...) the guardian gets
     * one SMS per subject; the push stays one per student.
     *
     * Given student ids, only those students get a message; a subject listed
     * for a student in $skipSubjectsByStudent is left out of their message
     * (they already have it).
     *
     * @param  list<int>  $subjectIds
     * @param  list<int>|null  $studentIds
     * @param  array<int, list<int>>  $skipSubjectsByStudent
     * @return array{messages: Collection<int, ExamNotificationMessage>, students_without_marks: int}
     */
    public function handle(Exam $exam, array $subjectIds, ?array $studentIds = null, array $skipSubjectsByStudent = []): array
    {
        $exam->loadMissing(['examType:id,name', 'class:id,name']);
        $setting = SmsSetting::current();
        $language = $setting->smsLanguage();
        $gradeScales = GradeScale::cached();
        $isSmsPerSubject = Str::contains($setting->template(SmsEvent::ExamSubjectMarks), array_keys(SmsEvent::subjectMarksPlaceholders()));

        $configs = ExamSubjectConfig::query()
            ->where('exam_id', $exam->id)
            ->whereIn('subject_id', $subjectIds)
            ->with('subject:id,name,name_bn,code,sort_order')
            ->get()
            ->sortBy(fn (ExamSubjectConfig $config): array => [(int) $config->subject?->sort_order, (int) $config->subject_id])
            ->values();

        $results = $this->resultsWithMarks($exam, $configs->pluck('subject_id')->all(), $studentIds);
        $resultsByStudent = $results
            ->reject(fn (StudentResult $result): bool => in_array((int) $result->subject_id, $skipSubjectsByStudent[$result->student_id] ?? [], true))
            ->groupBy('student_id');

        $messages = $resultsByStudent
            ->map(function (Collection $results) use ($exam, $configs, $gradeScales, $setting, $language, $isSmsPerSubject): ?ExamNotificationMessage {
                $resultsBySubject = $results->keyBy('subject_id');

                $sentConfigs = $configs
                    ->filter(fn (ExamSubjectConfig $config): bool => $resultsBySubject->has($config->subject_id))
                    ->values();
                $subjects = $sentConfigs
                    ->map(fn (ExamSubjectConfig $config): array => $this->subjectValues($config, $resultsBySubject->get($config->subject_id), $gradeScales, $language))
                    ->values();
                $sentSubjectIds = $sentConfigs->map(fn (ExamSubjectConfig $config): int => (int) $config->subject_id)->all();

                if ($subjects->isEmpty()) {
                    return null;
                }

                /** @var StudentProfile $student */
                $student = $results->first()->student;
                $marks = $subjects->pluck('marks')->implode(', ');
                $examName = (string) $exam->examType?->name;
                $studentValues = $this->studentPlaceholders($student) + [
                    'roll' => (string) $student->roll_no,
                    'exam' => $examName,
                ];

                $smsTexts = $isSmsPerSubject
                    ? $subjects->map(fn (array $values): string => $setting->render(SmsEvent::ExamSubjectMarks, $studentValues + $values, SmsEvent::optionalSubjectMarksKeys()))->all()
                    : [$setting->render(SmsEvent::ExamSubjectMarks, $studentValues + ['marks' => $marks])];

                return new ExamNotificationMessage(
                    student: $student,
                    pushBody: "{$examName}: {$marks}",
                    smsTexts: $smsTexts,
                    smsSubjectIds: $isSmsPerSubject ? array_map(fn (int $subjectId): array => [$subjectId], $sentSubjectIds) : [$sentSubjectIds],
                );
            })
            ->filter()
            ->values();

        return [
            'messages' => $messages,
            'students_without_marks' => $this->countStudentsWithoutMarks($exam, $configs, $results->groupBy('student_id'), $studentIds),
        ];
    }

    /**
     * Active students with marks entered in at least one of the subjects -
     * the ones the admin can pick to send to - in roll order.
     *
     * @param  list<int>  $subjectIds
     * @return Collection<int, StudentProfile>
     */
    public function studentsWithMarks(Exam $exam, array $subjectIds): Collection
    {
        return $this->resultsWithMarks($exam, $subjectIds)
            ->map(fn (StudentResult $result): StudentProfile => $result->student)
            ->unique('id')
            ->sortBy(fn (StudentProfile $student): array => [(int) $student->roll_no, (int) $student->id])
            ->values();
    }

    /**
     * The exam's results with marks typed in, for active students.
     *
     * @param  list<int>  $subjectIds
     * @param  list<int>|null  $studentIds
     * @return Collection<int, StudentResult>
     */
    private function resultsWithMarks(Exam $exam, array $subjectIds, ?array $studentIds = null): Collection
    {
        return StudentResult::query()
            ->where('exam_id', $exam->id)
            ->whereIn('subject_id', $subjectIds)
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('student_id', $studentIds))
            ->whereHas('student', fn (Builder $query) => $query->active())
            ->with(['student.user:id,name,phone', 'student.class:id,name'])
            ->get()
            ->filter(fn (StudentResult $result): bool => $this->hasMarks($result))
            ->values();
    }

    /**
     * One subject's placeholder values. `marks` is the short line used in a
     * combined message - "গণিত 72/100 (A)", or "গণিত অনুপস্থিত" for an absent
     * student. A part the subject doesn't have in this exam, and every part
     * of a subject the student missed, is left empty so its line drops out
     * of a multi-line SMS.
     *
     * @param  Collection<int, GradeScale>  $gradeScales
     * @return array{marks: string, subject: string, subject_code: string, mcq: string, mcq_full: string, cq: string, cq_full: string, practical: string, practical_full: string, total: string, total_full: string, grade: string}
     */
    private function subjectValues(ExamSubjectConfig $config, StudentResult $result, Collection $gradeScales, SmsLanguage $language): array
    {
        $name = $this->subjectName($config, $language);
        $absent = $language === SmsLanguage::Bangla ? 'অনুপস্থিত' : 'Absent';
        $fullMarks = $result->resolveFullMarks((float) ($config->total_marks ?: 100));
        $isAbsent = ! $result->hasWeightedResult() && $result->is_absent;
        $grade = $isAbsent ? '' : (string) $this->resolveSubjectOutcome->execute($result, $config, $gradeScales)['grade']?->letter_grade;
        $total = $isAbsent ? $absent : $this->formatNumber($result->effective_marks);

        return [
            'marks' => $isAbsent
                ? "{$name} {$absent}"
                : sprintf('%s %s/%s%s', $name, $total, $this->formatNumber($fullMarks), $grade !== '' ? " ({$grade})" : ''),
            'subject' => $name,
            'subject_code' => (string) $config->subject?->code,
            ...$this->partValues('mcq', $isAbsent ? null : $config->mcq_total, $result->mcq_marks, $result->is_theory_absent, $absent),
            ...$this->partValues('cq', $isAbsent ? null : $config->written_total, $result->written_marks, $result->is_theory_absent, $absent),
            ...$this->partValues('practical', $isAbsent ? null : $config->practical_total, $result->practical_marks, $result->is_practical_absent, $absent),
            'total' => $total,
            'total_full' => $this->formatNumber($fullMarks),
            'grade' => $grade,
        ];
    }

    /**
     * A part's obtained and full marks, both empty when the subject has no
     * such part in this exam (or the student missed the whole subject).
     *
     * @return array<string, string>
     */
    private function partValues(string $key, mixed $partTotal, ?float $obtained, bool $isAbsent, string $absent): array
    {
        if ((float) $partTotal <= 0) {
            return [$key => '', "{$key}_full" => ''];
        }

        return [
            $key => match (true) {
                $obtained !== null => $this->formatNumber($obtained),
                $isAbsent => $absent,
                default => '-',
            },
            "{$key}_full" => $this->formatNumber((float) $partTotal),
        ];
    }

    /**
     * The subject's name in the SMS language: the name written for this
     * exam first, then the subject's own name.
     */
    private function subjectName(ExamSubjectConfig $config, SmsLanguage $language): string
    {
        $candidates = $language === SmsLanguage::Bangla
            ? [$config->subject_name_bn, $config->subject?->name_bn, $config->subject_name, $config->subject?->name]
            : [$config->subject_name, $config->subject?->name];

        return (string) collect($candidates)->first(fn (?string $name): bool => filled($name), '-');
    }

    /**
     * A row saved before any marks were typed in is not a result yet.
     */
    private function hasMarks(StudentResult $result): bool
    {
        return $result->is_absent
            || $result->hasWeightedResult()
            || $result->mcq_marks !== null
            || $result->written_marks !== null
            || $result->practical_marks !== null;
    }

    private function formatNumber(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    /**
     * Active students of the exam's class (or of the chosen students) still
     * missing marks in at least one of the chosen subjects - shown to the
     * admin as a warning.
     *
     * @param  Collection<int, ExamSubjectConfig>  $configs
     * @param  Collection<int, Collection<int, StudentResult>>  $resultsByStudent
     * @param  list<int>|null  $studentIds
     */
    private function countStudentsWithoutMarks(Exam $exam, Collection $configs, Collection $resultsByStudent, ?array $studentIds): int
    {
        if ($configs->isEmpty()) {
            return 0;
        }

        return StudentProfile::query()
            ->active()
            ->sittingExam($exam)
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('id', $studentIds))
            ->pluck('id')
            ->filter(fn (int $studentId): bool => ($resultsByStudent->get($studentId)?->count() ?? 0) < $configs->count())
            ->count();
    }
}
