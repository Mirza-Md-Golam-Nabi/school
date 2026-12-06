<?php

use App\Actions\BuildCombinedClassAdmitCardsPdfAction;
use App\Actions\GenerateAdmitCardsForExamAction;
use App\Actions\RenderAdmitCardPdfAction;
use App\Enums\AdmitCardDesign;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Jobs\GenerateAdmitCardPdfJob;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\AdmitCardBranding;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mpdf\Mpdf;

uses(RefreshDatabase::class);

function makeCompactTestExam(Classes $class): Exam
{
    return Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => 2026,
        'start_date' => '2026-01-02',
        'end_date' => '2026-01-12',
        'is_published' => true,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function makeCompactTestStudent(Classes $class, int $roll = 1, array $attributes = []): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['name' => $attributes['name'] ?? 'Ayesha Siddika', 'user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'session_year' => 2026,
        'gender' => Gender::Female,
        'status' => StudentStatus::Active,
        ...collect($attributes)->except('name')->all(),
    ]);
}

function makeCompactTestCard(StudentProfile $student, Exam $exam, AdmitCardDesign $design = AdmitCardDesign::Compact, array $attributes = []): AdmitCard
{
    return AdmitCard::create([
        'student_id' => $student->id,
        'exam_id' => $exam->id,
        'page_size' => 'A4',
        'design' => $design,
        ...$attributes,
    ]);
}

function countPdfPages(string $pdf): int
{
    return preg_match_all('/\/Type\s*\/Page[^s]/', $pdf);
}

it('prints the student details, exam name and guardian mobile on the compact card without a routine', function () {
    $class = Classes::create(['name' => 'Class Nine', 'order' => 9]);
    $group = Group::create(['name' => 'Science', 'is_active' => true]);
    $section = Section::create(['class_id' => $class->id, 'name' => 'Rose']);
    $student = makeCompactTestStudent($class, 7, [
        'current_group_id' => $group->id,
        'current_section_id' => $section->id,
        'registration_no' => '2504000142',
        'guardian_phone' => '01712345678',
    ]);
    $admitCard = makeCompactTestCard($student, makeCompactTestExam($class));

    $html = view('documents.admit-card-compact', ['admitCard' => $admitCard])->render();

    expect($html)->toContain('Admit Card', 'Half Yearly (2026)', 'Ayesha Siddika', 'Class Nine', '07', 'Science', 'Rose', 'Student ID', $student->fresh()->idCardNumber(), 'Session', '2026', 'Registration No', '2504000142', 'Mobile No', '01712345678', 'Powered by: Next Fusion')
        ->not->toContain('Examination Routine', 'EXAMINATION ROUTINE');

    expect(strpos($html, '>Student ID<'))->toBeLessThan(strpos($html, '>Session<'));
});

it('leaves out details the student does not have but always shows the registration no', function () {
    $class = Classes::create(['name' => 'Class Three', 'order' => 3]);
    $admitCard = makeCompactTestCard(makeCompactTestStudent($class), makeCompactTestExam($class));

    $html = view('documents.admit-card-compact', ['admitCard' => $admitCard])->render();

    expect($html)->toContain('Registration No')
        ->not->toContain('Mobile No', '>Group<', '>Section<');
});

it('prints the compact card student info in বাংলা', function () {
    $class = Classes::create(['name' => 'Class Three', 'name_bn' => 'তৃতীয় শ্রেণি', 'order' => 3]);
    $student = makeCompactTestStudent($class, 7, ['guardian_phone' => '01712345678']);
    $admitCard = makeCompactTestCard($student, makeCompactTestExam($class), attributes: ['student_info_language' => 'bn']);

    $html = view('documents.admit-card-compact', ['admitCard' => $admitCard])->render();

    expect($html)->toContain(__('Admit Card', [], 'bn'), __('Roll No', [], 'bn'), __('Mobile No', [], 'bn'), __('Photo', [], 'bn'), 'তৃতীয় শ্রেণি', '০৭')
        ->not->toContain('Roll No', 'Class Three', 'Mobile No')
        ->and(app()->getLocale())->toBe('en');
});

it('fits three compact admit cards on each A4 page of the class sheet, even with long names', function () {
    $class = Classes::create(['name' => 'Class Nine', 'order' => 9]);
    $exam = makeCompactTestExam($class);
    $group = Group::create(['name' => 'Business Studies', 'is_active' => true]);
    $section = Section::create(['class_id' => $class->id, 'name' => 'Shapla']);

    collect(range(1, 7))->each(fn (int $roll) => makeCompactTestCard(makeCompactTestStudent($class, $roll, [
        'name' => 'Mohammad Abdullah Al Mamun Chowdhury Siddiqui',
        'current_group_id' => $group->id,
        'current_section_id' => $section->id,
        'registration_no' => '2504000142',
        'guardian_phone' => '01712345678',
    ]), $exam));

    $pdf = app(BuildCombinedClassAdmitCardsPdfAction::class)->buildBundle($exam)['pdf'];

    expect(countPdfPages($pdf))->toBe(3);
});

it('makes every compact card 87mm tall, however many details it has, so three fill the page evenly', function () {
    $class = Classes::create(['name' => 'Class Nine', 'order' => 9]);
    $exam = makeCompactTestExam($class);
    $group = Group::create(['name' => 'Science', 'is_active' => true]);
    $section = Section::create(['class_id' => $class->id, 'name' => 'Rose']);

    $fewDetails = makeCompactTestCard(makeCompactTestStudent($class, 1), $exam);
    $allDetails = makeCompactTestCard(makeCompactTestStudent($class, 2, [
        'name' => 'Mohammad Abdullah Al Mamun Chowdhury Siddiqui',
        'current_group_id' => $group->id,
        'current_section_id' => $section->id,
        'registration_no' => '2504000142',
        'guardian_phone' => '01712345678',
    ]), $exam);
    $allDetailsInBangla = makeCompactTestCard(makeCompactTestStudent($class, 3, [
        'name' => 'Mohammad Abdullah Al Mamun Chowdhury Siddiqui',
        'current_group_id' => $group->id,
        'current_section_id' => $section->id,
        'registration_no' => '2504000142',
        'guardian_phone' => '01712345678',
    ]), $exam, attributes: ['student_info_language' => 'bn']);

    $measureCardHeight = function (AdmitCard $admitCard): float {
        $mpdf = (new class
        {
            use BuildsMpdfDocuments;

            public function make(): Mpdf
            {
                return $this->makeMpdf();
            }
        })->make();

        // The sheet's 198mm wide card (A4 less 6mm on each side).
        $mpdf->WriteHTML('<html><head><style>@page { margin: 0 6mm; }</style>'.view('documents.partials.admit-card-compact-styles')->render().'</head><body>'
            .view('documents.partials.admit-card-compact-card', ['admitCard' => $admitCard, 'branding' => AdmitCardBranding::fromSettings()])->render()
            .'</body></html>');

        return $mpdf->y - $mpdf->tMargin;
    };

    expect($measureCardHeight($fewDetails))->toEqualWithDelta(87, 0.5)
        ->and($measureCardHeight($allDetails))->toEqualWithDelta(87, 0.5)
        ->and($measureCardHeight($allDetailsInBangla))->toEqualWithDelta(87, 0.5);
});

it('starts each design on its own page in the class sheet', function () {
    $class = Classes::create(['name' => 'Class Three', 'order' => 3]);
    $exam = makeCompactTestExam($class);

    makeCompactTestCard(makeCompactTestStudent($class, 1), $exam, AdmitCardDesign::WithRoutine);
    makeCompactTestCard(makeCompactTestStudent($class, 2), $exam);
    makeCompactTestCard(makeCompactTestStudent($class, 3), $exam);

    $pdf = app(BuildCombinedClassAdmitCardsPdfAction::class)->buildBundle($exam)['pdf'];

    expect(countPdfPages($pdf))->toBe(2);
});

it('puts a single compact card on an A5 landscape page, as wide as A4', function () {
    $class = Classes::create(['name' => 'Class Three', 'order' => 3]);
    $admitCard = makeCompactTestCard(makeCompactTestStudent($class), makeCompactTestExam($class), attributes: ['page_size' => 'A5']);

    $pdf = app(RenderAdmitCardPdfAction::class)->handle($admitCard);

    expect($pdf)->toContain('/MediaBox [0 0 595.280 419.530]');
});

it('generates compact cards and their PDF', function () {
    Queue::fake();
    $class = Classes::create(['name' => 'Class Three', 'order' => 3]);
    makeCompactTestStudent($class);
    $exam = makeCompactTestExam($class);

    $result = app(GenerateAdmitCardsForExamAction::class)->handle($exam, design: AdmitCardDesign::Compact);
    $card = AdmitCard::sole();

    expect($result['created'])->toBe(1)
        ->and($card->design)->toBe(AdmitCardDesign::Compact);

    (new GenerateAdmitCardPdfJob($card->id))->handle();

    expect($card->refresh()->is_generated)->toBeTrue();
});
