<?php

use App\Actions\PromoteStudentsAction;
use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
use App\Actions\StudentCertificates\IssueTestimonialAction;
use App\Actions\StudentCertificates\ResolveTestimonialClassesAction;
use App\Enums\BoardExam;
use App\Enums\EducationBoard;
use App\Enums\ExamConfigType;
use App\Enums\PromotionStatus;
use App\Enums\StudentCertificateType;
use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\ViewStudentProfile;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\StudentCertificate;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->class5 = Classes::create(['name' => 'Class 5', 'name_bn' => 'পঞ্চম', 'order' => 5, 'is_active' => true]);
    $this->class6 = Classes::create(['name' => 'Class 6', 'name_bn' => 'ষষ্ঠ', 'order' => 6, 'is_active' => true]);
    $this->class10 = Classes::create(['name' => 'Class 10', 'name_bn' => 'দশম', 'order' => 10, 'is_active' => true]);
    $this->student = createInvoiceTestStudent($this->class5, 3);
    $this->year = $this->student->session_year;
});

function rankInMainExam(StudentProfile $student, float $gpa, bool $isPublished = true): void
{
    $type = ExamType::create(['name' => 'Annual', 'is_active' => true]);
    $type->examTypeConfig()->create(['type' => ExamConfigType::Main]);
    $exam = Exam::create([
        'exam_type_id' => $type->id,
        'class_id' => $student->current_class_id,
        'session_year' => $student->session_year,
        'start_date' => "{$student->session_year}-11-01",
        'end_date' => "{$student->session_year}-11-20",
        'is_published' => $isPublished,
    ]);
    StudentMeritRanking::create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'class_id' => $student->current_class_id,
        'total_marks' => 500,
        'gpa' => $gpa,
        'class_rank' => $gpa > 0 ? 1 : null,
    ]);
}

function promoteTo(StudentProfile $student, Classes $class, User $by, PromotionStatus $status = PromotionStatus::Promoted): StudentProfile
{
    app(PromoteStudentsAction::class)->handle([$student->id => [
        'status' => $status->value,
        'class_id' => $class->id,
        'section_id' => null,
        'group_id' => null,
        'roll_no' => 20,
        'remarks' => null,
    ]], $by->id);

    return $student->fresh();
}

/**
 * @param  array<string, mixed>  $data
 */
function issueTestimonial(StudentProfile $student, Classes $class, User $by, array $data = []): StudentCertificate
{
    return app(IssueTestimonialAction::class)->handle($student, [
        'class_key' => "{$class->id}-".now()->year,
        'conduct' => StudentConduct::Good,
        ...$data,
    ], $by);
}

it('certifies class 5 with its own roll and result after the student moved to class 6', function () {
    rankInMainExam($this->student, 4.5);
    $student = promoteTo($this->student, $this->class6, $this->admin);

    $certificate = issueTestimonial($student, $this->class5, $this->admin);

    expect($certificate->certificate_no)->toBe('TM-'.now()->year.'-0001')
        ->and($certificate->class_id)->toBe($this->class5->id)
        ->and($certificate->roll_no)->toBe(3)
        ->and((float) $certificate->gpa)->toBe(4.5)
        ->and($certificate->passing_year)->toBe($this->year)
        ->and($certificate->content['bn']['title'])->toBe('প্রশংসাপত্র')
        ->and($certificate->content['bn']['body'])->toContain('পঞ্চম শ্রেণি')->toContain('৪.৫০')
        ->and($certificate->content['en']['body'])->toContain('GPA <strong>4.50</strong>')->not->toContain('{')->not->toContain('[')
        ->and($student->fresh()->status)->toBe(StudentStatus::Active)
        ->and($student->fresh()->current_class_id)->toBe($this->class6->id);
});

it('offers only testimonial classes, and a repeated class only once it is passed', function () {
    $resolve = fn (StudentProfile $student) => app(ResolveTestimonialClassesAction::class)->forStudent($student);

    expect($resolve($this->student)->sole()['passed'])->toBeNull();

    rankInMainExam($this->student, 0);
    expect($resolve($this->student)->sole()['passed'])->toBeFalse();

    $repeating = promoteTo($this->student, $this->class5, $this->admin, PromotionStatus::Repeated);
    expect($resolve($repeating)->sole()['session_year'])->toBe($this->year + 1);

    expect($resolve(createInvoiceTestStudent($this->class6, 9)))->toBeEmpty();
});

it('refuses a student who failed the class', function () {
    rankInMainExam($this->student, 0);

    issueTestimonial($this->student, $this->class5, $this->admin);
})->throws(ValidationException::class);

it('does not use a result that is not published yet', function () {
    rankInMainExam($this->student, 4.5, isPublished: false);

    expect(issueTestimonial($this->student, $this->class5, $this->admin)->gpa)->toBeNull();
});

it('allows one valid testimonial for a class, and a new one after cancelling', function () {
    $first = issueTestimonial($this->student, $this->class5, $this->admin);

    expect(fn () => issueTestimonial($this->student, $this->class5, $this->admin))->toThrow(ValidationException::class);

    $first->cancel('Wrong name', $this->admin);

    expect(issueTestimonial($this->student, $this->class5, $this->admin)->isIssued())->toBeTrue();
});

it('prints the board result from the profile page form', function () {
    $student = createInvoiceTestStudent($this->class10, 4);
    $this->actingAs($this->admin);

    Livewire::test(ViewStudentProfile::class, ['record' => $student->id])
        ->callAction('issueCertificate', [
            'type' => StudentCertificateType::Testimonial->value,
            'class_key' => "{$this->class10->id}-{$this->year}",
            'conduct' => StudentConduct::Excellent->value,
            'has_board_result' => true,
            'board_exam' => BoardExam::Ssc->value,
            'board' => EducationBoard::Dhaka->value,
            'board_year' => $this->year,
            'board_gpa' => '5.00',
            'board_roll' => '123456',
            'board_registration_no' => '987654',
            'issue_date' => today()->toDateString(),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $certificate = StudentCertificate::sole();

    expect($certificate->content['bn']['body'])->toContain('এসএসসি')->toContain('ঢাকা শিক্ষা বোর্ড')->toContain('১২৩৪৫৬')->toContain('৫.০০')
        ->and($certificate->content['en']['body'])->toContain('SSC')->toContain('Dhaka Education Board')->toContain('<strong>excellent</strong>')->toContain('987654');

    foreach (['bn', 'en'] as $language) {
        $pdf = app(BuildStudentCertificatePdfAction::class)->handle($certificate, $language);

        expect($pdf)->toStartWith('%PDF')->and(preg_match_all('/\/Type\s*\/Page\b/', $pdf))->toBe(1);
    }

    $this->get(route('student-certificates.verify', ['code' => $certificate->verification_code]))
        ->assertOk()
        ->assertSee('বৈধ প্রশংসাপত্র')
        ->assertSee('SSC');
});

it('tells why a second testimonial cannot be issued from the form', function () {
    $first = issueTestimonial($this->student, $this->class5, $this->admin);
    $this->actingAs($this->admin);

    Livewire::test(ViewStudentProfile::class, ['record' => $this->student->id])
        ->callAction('issueCertificate', [
            'type' => StudentCertificateType::Testimonial->value,
            'class_key' => "{$this->class5->id}-{$this->year}",
            'conduct' => StudentConduct::Good->value,
            'issue_date' => today()->toDateString(),
        ])
        ->assertNotified("এই শ্রেণির প্রশংসাপত্র আগেই দেওয়া হয়েছে ({$first->certificate_no})।");

    expect(StudentCertificate::count())->toBe(1);
});

it('says so when the student has no class to certify', function () {
    $this->actingAs($this->admin);

    Livewire::test(ViewStudentProfile::class, ['record' => createInvoiceTestStudent($this->class6, 9)->id])
        ->callAction('issueCertificate', [
            'type' => StudentCertificateType::Testimonial->value,
            'conduct' => StudentConduct::Good->value,
            'issue_date' => today()->toDateString(),
        ])
        ->assertHasActionErrors(['class_key']);
});
