<?php

namespace App\Actions\StudentCertificates;

use App\Enums\StudentConduct;
use App\Models\Classes;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Issues the testimonials of many students of one class and session at once.
 * A student who cannot get one (already has it, failed, fees due...) is
 * skipped with the reason, the rest still get theirs.
 */
class IssueClassTestimonialsAction
{
    public function __construct(
        private ResolveTestimonialClassesAction $testimonialClasses,
        private IssueTestimonialAction $issueTestimonial,
    ) {}

    /**
     * @param  array{conduct: StudentConduct, issue_date?: Carbon|string|null}  $data
     * @param  list<int>|null  $studentIds  only these students; null = everyone who passed and has none yet
     * @return array{issued: int, skipped: array<string, string>} skipped: student's name => why
     */
    public function handle(Classes $class, int $sessionYear, array $data, User $issuedBy, ?array $studentIds = null): array
    {
        $candidates = $this->testimonialClasses->forClass($class, $sessionYear);

        $candidates = $studentIds === null
            ? $candidates->filter(fn (array $candidate): bool => $candidate['passed'] === true && $candidate['certificate'] === null)
            : $candidates->only($studentIds);

        $issued = 0;
        $skipped = [];

        foreach ($candidates as $candidate) {
            $student = $candidate['student'];

            try {
                $this->issueTestimonial->issueFor($student, $candidate, $data, $issuedBy);
                $issued++;
            } catch (ValidationException $exception) {
                $skipped[($student->user?->name ?? $student->name_bn)." (রোল {$candidate['roll_no']})"] = $exception->getMessage();
            }
        }

        return ['issued' => $issued, 'skipped' => $skipped];
    }
}
