<?php

namespace App\Actions\StudentCertificates;

use App\Enums\PromotionStatus;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\StudentClassHistory;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Support\TestimonialClasses;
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
        $classIds = TestimonialClasses::ids();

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
