<?php

namespace App\Actions\StudentCertificates;

use App\Enums\PromotionStatus;
use App\Enums\StudentCertificateType;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\StudentCertificate;
use App\Models\StudentClassHistory;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Support\CertificateSettings;
use Illuminate\Support\Collection;

/**
 * Which of a student's classes a testimonial can be given for, with the
 * class, section, roll and result the student had there. A class left by
 * promotion or graduation counts as passed; the class the student is still
 * in counts as passed by its published Main exam. `passed` is null when the
 * school has no result there yet.
 *
 * @phpstan-type TestimonialClass array{class: Classes, class_id: int, section_id: ?int, group_id: ?int, roll_no: ?int, session_year: int, batch_session_year: ?int, passed: ?bool, exam_name: ?string, gpa: ?float}
 */
class ResolveTestimonialClassesAction
{
    /**
     * Newest first, one row for a class (the last time it was attended).
     *
     * @return Collection<string, TestimonialClass> keyed by "class-session"
     */
    public function forStudent(StudentProfile $student): Collection
    {
        $classIds = CertificateSettings::testimonialClassIds();

        $enrolments = $student->classHistories()
            ->with('class')
            ->whereIn('class_id', $classIds)
            ->whereIn('status', [PromotionStatus::Promoted, PromotionStatus::Graduated])
            ->latest('id')
            ->get()
            ->map(fn (StudentClassHistory $history): array => $this->enrolment($history, $history->class_id, $history->section_id, $history->group_id));

        if (in_array($student->current_class_id, $classIds, true) && $student->session_year !== null) {
            $enrolments->push($this->enrolment($student, $student->current_class_id, $student->current_section_id, $student->current_group_id));
        }

        return $enrolments
            // A history row comes first, so it wins over the same class still on the profile.
            ->unique(fn (array $enrolment): string => $this->key($enrolment))
            ->sortByDesc('session_year')
            ->unique('class_id')
            ->filter(fn (array $enrolment): bool => $enrolment['class'] !== null)
            ->map(fn (array $enrolment): array => $this->withResult($enrolment, $this->publishedMainExam($enrolment['class_id'], $enrolment['session_year'])
                ?->meritRankings()
                ->where('student_id', $student->id)
                ->with('exam.examType')
                ->first()))
            ->keyBy(fn (array $enrolment): string => $this->key($enrolment));
    }

    /**
     * Everyone who was in the class in that session, in roll order - still
     * there or already promoted - with the valid testimonial they have for it.
     *
     * @return Collection<int, TestimonialClass> keyed by student ID, each with `student` and `certificate` added
     */
    public function forClass(Classes $class, int $sessionYear): Collection
    {
        $histories = StudentClassHistory::query()
            ->with(['class', 'student.user'])
            ->where('class_id', $class->id)
            ->where('session_year', $sessionYear)
            ->whereIn('status', [PromotionStatus::Promoted, PromotionStatus::Graduated])
            ->whereHas('student')
            ->latest('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');

        $current = StudentProfile::query()
            ->with(['class', 'user'])
            ->where('current_class_id', $class->id)
            ->where('session_year', $sessionYear)
            ->whereNotIn('id', $histories->keys())
            ->get()
            ->keyBy('id');

        $studentIds = [...$histories->keys(), ...$current->keys()];

        $rankings = $this->publishedMainExam($class->id, $sessionYear)
            ?->meritRankings()
            ->whereIn('student_id', $studentIds)
            ->with('exam.examType')
            ->get()
            ->keyBy('student_id') ?? collect();

        $certificates = StudentCertificate::query()
            ->issued()
            ->where('type', StudentCertificateType::Testimonial)
            ->where('class_id', $class->id)
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy('student_id');

        return collect($studentIds)
            ->mapWithKeys(fn (int $studentId): array => [$studentId => [
                ...$this->withResult(
                    ($history = $histories->get($studentId)) !== null
                        ? $this->enrolment($history, $history->class_id, $history->section_id, $history->group_id)
                        : $this->enrolment($current[$studentId], $class->id, $current[$studentId]->current_section_id, $current[$studentId]->current_group_id),
                    $rankings->get($studentId),
                ),
                'student' => $history?->student ?? $current[$studentId],
                'certificate' => $certificates->get($studentId),
            ]])
            ->sortBy('roll_no');
    }

    private function publishedMainExam(int $classId, int $sessionYear): ?Exam
    {
        return Exam::query()->mainOf($classId, $sessionYear)->where('is_published', true)->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function enrolment(StudentClassHistory|StudentProfile $source, ?int $classId, ?int $sectionId, ?int $groupId): array
    {
        return [
            'class' => $source->class,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'group_id' => $groupId,
            'roll_no' => $source->roll_no !== null ? (int) $source->roll_no : null,
            'session_year' => $source->session_year,
            'batch_session_year' => $source->batch_session_year,
            'passed' => $source instanceof StudentClassHistory ? true : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $enrolment
     * @return TestimonialClass
     */
    private function withResult(array $enrolment, ?StudentMeritRanking $ranking): array
    {
        $isPassed = $ranking?->isPassed();

        return [
            ...$enrolment,
            'passed' => $enrolment['passed'] ?? $isPassed,
            'exam_name' => $isPassed ? $ranking->exam?->examType?->name : null,
            'gpa' => $isPassed ? $ranking->gpa : null,
        ];
    }

    /**
     * @param  array{class_id: int, session_year: int}  $enrolment
     */
    private function key(array $enrolment): string
    {
        return "{$enrolment['class_id']}-{$enrolment['session_year']}";
    }
}
