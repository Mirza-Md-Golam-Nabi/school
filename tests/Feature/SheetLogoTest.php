<?php

use App\Actions\BuildExamResultReport;
use App\Actions\BuildExamResultReportPdfAction;
use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildExamTabulationSheetPdfAction;
use App\Actions\CalculateExamRankings;
use App\Enums\ClassLevel;
use App\Enums\Gender;
use App\Enums\LogoSheet;
use App\Enums\MarksheetLogoPosition;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\InstituteSettings\PrintDocumentSettings;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\SchoolSetting;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const LEFT_LOGO_PATTERN = '/<td[^>]*>\s*<img[^>]*alt="Logo"[^>]*>\s*<\/td>\s*<td[^>]*>\s*<div class="school-name">Test School<\/div>/';

const TOP_LOGO_PATTERN = '/<div class="header">\s*<img[^>]*alt="Logo"[^>]*>\s*<div class="school-name">Test School<\/div>/';

beforeEach(function () {
    Storage::fake('public');

    SchoolSetting::set('school_name', 'Test School');
    SchoolSetting::set('school_address', 'Main Road, Dhaka');
    SchoolSetting::set('school_logo', UploadedFile::fake()->image('logo.png', 200, 200)->store('school-settings', 'public'));
});

/**
 * A class 7 exam with one passed student, its rankings calculated.
 */
function makeSheetLogoExam(): Exam
{
    $class = Classes::create(['name' => 'Class 7', 'level' => ClassLevel::Secondary, 'order' => 7, 'has_group' => false]);
    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual'])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now(),
        'end_date' => now()->addDays(5),
        'is_published' => false,
    ]);
    $subject = Subject::create(['name' => 'Bangla', 'has_mcq' => false]);

    ClassGroupSubject::create([
        'class_id' => $class->id,
        'subject_id' => $subject->id,
        'subject_type' => SubjectType::Compulsory,
    ]);
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => 100,
        'total_marks' => 100,
        'pass_mark' => 33,
    ]);

    $student = StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $class->id,
        'student_id' => $student->id,
        'written_marks' => 80,
    ]);

    app(CalculateExamRankings::class)->execute($exam);

    return $exam->fresh();
}

/**
 * The sheet's HTML in every layout it has; the grouped tabulation sheet gets two groups.
 *
 * @return array<string, string>
 */
function renderLogoSheets(Exam $exam, LogoSheet $sheet): array
{
    if ($sheet === LogoSheet::ExamReport) {
        return ['report' => view('documents.exam-result-report', app(BuildExamResultReport::class)->handle($exam))->render()];
    }

    $detail = app(BuildExamTabulationSheetDetail::class)->handle($exam);
    $block = ['group' => new Group(['name' => 'Science']), 'columns' => $detail['columns'], 'rows' => $detail['rows']];

    return [
        'primary' => view('documents.tabulation-sheet-primary', $detail)->render(),
        'secondary' => view('documents.tabulation-sheet-secondary', $detail)->render(),
        'grouped' => view('documents.tabulation-sheet-secondary-grouped', [...$detail, 'blocks' => [$block, $block]])->render(),
    ];
}

it('prints the logo on the left of every school header by default', function (LogoSheet $sheet) {
    foreach (renderLogoSheets(makeSheetLogoExam(), $sheet) as $html) {
        expect($html)->toMatch(LEFT_LOGO_PATTERN)
            ->and(substr_count($html, 'alt="Logo"'))->toBe(substr_count($html, 'class="school-name"'));
    }
})->with(LogoSheet::cases());

it('prints the logo above the school name when the school puts it there', function (LogoSheet $sheet) {
    SchoolSetting::set($sheet->positionSetting(), MarksheetLogoPosition::Top->value);

    foreach (renderLogoSheets(makeSheetLogoExam(), $sheet) as $html) {
        expect($html)->toMatch(TOP_LOGO_PATTERN)->not->toMatch(LEFT_LOGO_PATTERN);
    }
})->with(LogoSheet::cases());

it('prints only the name and address when the logo is switched off or not uploaded', function (LogoSheet $sheet, string $setting, string $value) {
    SchoolSetting::set($setting === 'show' ? $sheet->showSetting() : $setting, $value);

    foreach (renderLogoSheets(makeSheetLogoExam(), $sheet) as $html) {
        expect($html)->not->toContain('alt="Logo"')
            ->toContain('<div class="school-name">Test School</div>', 'Main Road, Dhaka');
    }
})->with(LogoSheet::cases())->with([
    'switched off' => ['show', '0'],
    'not uploaded' => ['school_logo', ''],
]);

it('keeps each sheet\'s logo choice apart from the other\'s', function () {
    SchoolSetting::set(LogoSheet::TabulationSheet->showSetting(), '0');

    $exam = makeSheetLogoExam();

    expect(renderLogoSheets($exam, LogoSheet::TabulationSheet)['secondary'])->not->toContain('alt="Logo"')
        ->and(renderLogoSheets($exam, LogoSheet::ExamReport)['report'])->toContain('alt="Logo"');
});

it('builds both PDFs with the logo in either position', function (MarksheetLogoPosition $position) {
    foreach (LogoSheet::cases() as $sheet) {
        SchoolSetting::set($sheet->positionSetting(), $position->value);
    }

    $exam = makeSheetLogoExam();

    expect(app(BuildExamTabulationSheetPdfAction::class)->handle($exam))->toStartWith('%PDF')
        ->and(app(BuildExamResultReportPdfAction::class)->handle($exam))->toStartWith('%PDF');
})->with(MarksheetLogoPosition::cases());

it('saves each sheet\'s logo choice in Institute Settings, keeping the position while the logo is off', function () {
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $tabulation = LogoSheet::TabulationSheet;
    $report = LogoSheet::ExamReport;

    Livewire::test(PrintDocumentSettings::class)
        ->assertSchemaStateSet([
            $tabulation->showSetting() => true,
            $tabulation->positionSetting() => MarksheetLogoPosition::Left,
            $report->showSetting() => true,
        ])
        ->fillForm([$tabulation->positionSetting() => MarksheetLogoPosition::Top->value, $report->showSetting() => false])
        ->assertFormFieldHidden($report->positionSetting())
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tabulation->logoPosition())->toBe(MarksheetLogoPosition::Top)
        ->and($tabulation->showsLogo())->toBeTrue()
        ->and($report->showsLogo())->toBeFalse();

    Livewire::test(PrintDocumentSettings::class)
        ->fillForm([$tabulation->showSetting() => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tabulation->showsLogo())->toBeFalse()
        ->and($tabulation->logoPosition())->toBe(MarksheetLogoPosition::Top);
});
