<?php

namespace App\Actions\StudentCertificates;

use App\Enums\BoardExam;
use App\Enums\EducationBoard;
use App\Enums\StudentCertificateType;
use App\Enums\StudentConduct;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\AcademicSession;
use App\Support\CertificateSettings;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Issues the testimonial for a class the student passed - also after they
 * were promoted or took a transfer certificate. One valid testimonial for a
 * class; the student's status and login stay as they are. With a board
 * result, that result is printed instead of the school's own exam.
 */
class IssueTestimonialAction
{
    public function __construct(
        private ResolveTestimonialClassesAction $testimonialClasses,
        private CreateStudentCertificateAction $createCertificate,
    ) {}

    /**
     * @param  array{class_key: ?string, conduct: StudentConduct, issue_date?: Carbon|string|null, board?: array{exam: BoardExam, board: EducationBoard, year: int|string, gpa: float|string, roll?: ?string, registration_no?: ?string}|null}  $data
     */
    public function handle(StudentProfile $student, array $data, User $issuedBy): StudentCertificate
    {
        $passedClass = $this->testimonialClasses->forStudent($student)->get((string) $data['class_key']);

        if ($passedClass === null) {
            throw ValidationException::withMessages(['class_key' => 'এই শ্রেণির প্রশংসাপত্র দেওয়া যায় না।']);
        }

        return $this->issueFor($student, $passedClass, $data, $issuedBy);
    }

    /**
     * @param  array<string, mixed>  $passedClass  a row of ResolveTestimonialClassesAction
     * @param  array<string, mixed>  $data  as in handle(), without class_key
     */
    public function issueFor(StudentProfile $student, array $passedClass, array $data, User $issuedBy): StudentCertificate
    {
        $board = $data['board'] ?? null;
        $showsGpa = CertificateSettings::showsGpa();

        if ($passedClass['passed'] === false && $board === null) {
            throw ValidationException::withMessages(['class_key' => 'এই শ্রেণির পরীক্ষায় শিক্ষার্থী পাস করেনি।']);
        }

        $alreadyIssued = $student->certificates()
            ->issued()
            ->where('type', StudentCertificateType::Testimonial)
            ->where('class_id', $passedClass['class_id'])
            ->value('certificate_no');

        if ($alreadyIssued !== null) {
            throw ValidationException::withMessages(['class_key' => "এই শ্রেণির প্রশংসাপত্র আগেই দেওয়া হয়েছে ({$alreadyIssued})।"]);
        }

        return $this->createCertificate->handle($student, StudentCertificateType::Testimonial, [
            ...Arr::only($passedClass, ['class_id', 'section_id', 'group_id', 'roll_no', 'session_year', 'batch_session_year']),
            'conduct' => $data['conduct'],
            ...($board === null ? [
                'exam_name' => $showsGpa ? $passedClass['exam_name'] : null,
                'gpa' => $showsGpa ? $passedClass['gpa'] : null,
                'passing_year' => AcademicSession::periodFor($passedClass['session_year'], $passedClass['class'])['end']->year,
            ] : [
                'board_exam' => $board['exam'],
                'board' => $board['board'],
                'gpa' => $board['gpa'],
                'passing_year' => $board['year'],
                'board_roll' => $board['roll'] ?? null,
                'board_registration_no' => $board['registration_no'] ?? null,
            ]),
        ], $data['issue_date'] ?? null, $issuedBy);
    }
}
