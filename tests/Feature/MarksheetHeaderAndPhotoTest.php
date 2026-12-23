<?php

use App\Actions\BuildStudentMarksDetail;
use App\Enums\AdmitCardDesign;
use App\Enums\Gender;
use App\Enums\MarksheetLogoPosition;
use App\Enums\MarksheetOrientation;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\SchoolSetting;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use App\Support\MarksheetLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

function makePhotoTestStudent(?string $photo, Gender $gender = Gender::Male): array
{
    $class = Classes::create(['name' => 'Class One', 'order' => 1]);
    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'is_published' => true,
    ]);

    $student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => $gender,
        'status' => StudentStatus::Active,
        'photo' => $photo,
    ]);

    return [$class, $exam, $student];
}

function renderPhotoTestMarksheet(?string $photo, Gender $gender = Gender::Male, ?MarksheetOrientation $orientation = null): string
{
    [$class, $exam, $student] = makePhotoTestStudent($photo, $gender);

    $subject = Subject::create(['name' => 'Bangla', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);
    ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'class_id' => $class->id, 'student_id' => $student->id, 'written_marks' => 80]);
    $ranking = StudentMeritRanking::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'class_id' => $class->id, 'total_marks' => 80, 'gpa' => 4.0, 'class_rank' => 1]);

    $marksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $exam->id]);
    ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)->handle($ranking);

    $orientation = $orientation?->value;

    return view('documents.marksheet', array_filter(compact('marksheet', 'rows', 'summary', 'orientation'), fn (mixed $value): bool => $value !== null))->render();
}

function storePhotoTestImage(string $name, string $directory): string
{
    return UploadedFile::fake()->image($name, 120, 150)->store($directory, 'public');
}

it('puts the school logo above the school name with a border under the header', function () {
    SchoolSetting::set('school_name', 'Test School');
    SchoolSetting::set('school_logo', storePhotoTestImage('logo.png', 'school-settings'));

    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<td class="header-side">\s*<\/td>\s*<td>\s*<img class="logo"[^>]*>\s*<div class="school-name">Test School<\/div>/')
        ->and($html)->toMatch('/\.header \{[^}]*border-bottom/');
});

it('puts the school logo in the left cell when the logo position is left', function () {
    SchoolSetting::set('school_name', 'Test School');
    SchoolSetting::set('school_logo', storePhotoTestImage('logo.png', 'school-settings'));
    SchoolSetting::set(MarksheetLayout::LOGO_POSITION_SETTING, MarksheetLogoPosition::Left->value);

    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<td class="header-side">\s*<img class="logo logo-left"[^>]*>\s*<\/td>\s*<td>\s*<div class="school-name">Test School<\/div>/')
        ->and(substr_count($html, 'alt="Logo"'))->toBe(1);
});

it('prints Powered by with the platform name at the bottom of the page footer', function () {
    config(['central.platform_name' => 'Acme Edu']);

    expect(renderPhotoTestMarksheet(null))
        ->toMatch('/<div class="powered-by">Powered by: Acme Edu<\/div>\s*<\/htmlpagefooter>/');
});

it('prints the student photo with the title beside it, then the details under both, in the left column', function () {
    $html = renderPhotoTestMarksheet(storePhotoTestImage('photo.jpg', 'student-profiles/photos'));

    expect($html)->toMatch('/<div class="student-col">\s*<div class="photo-col">\s*<img class="photo"[^>]*alt="Photo"[^>]*>\s*<\/div>\s*<div class="title-col">\s*<div class="title">.*?<\/div>\s*<\/div>\s*<div class="top-section-end"><\/div>\s*<table class="info">/s')
        ->and($html)->toContain('<td class="label">Student ID</td>', '<td class="label">Student Name</td>');
});

it('prints Marksheet on the first title line and the exam with its session on the second', function () {
    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<div class="title">Marksheet<br>Half Yearly '.now()->year.'<\/div>/');
});

it('sizes the title box from the institute setting and keeps it at the page centre', function (MarksheetOrientation $orientation, string $stored, string $width, string $marginLeft) {
    SchoolSetting::set(Marksheet::TITLE_WIDTH_SETTING, $stored);

    expect(renderPhotoTestMarksheet(null, orientation: $orientation))
        ->toMatch('/\.title-col \{\s*float: left;\s*width: '.$width.'mm;\s*margin-left: '.preg_quote($marginLeft).'mm;/');
})->with([
    'portrait default' => [MarksheetOrientation::Portrait, '64', '64', '31'],
    'portrait, wider than it allows' => [MarksheetOrientation::Portrait, '100', '75', '25.5'],
    'landscape default' => [MarksheetOrientation::Landscape, '64', '64', '78.5'],
    'landscape wide' => [MarksheetOrientation::Landscape, '120', '120', '50.5'],
]);

it('keeps a title width outside the allowed range within it', function (string $stored, int $expected, MarksheetOrientation $orientation = MarksheetOrientation::Landscape) {
    SchoolSetting::set(Marksheet::TITLE_WIDTH_SETTING, $stored);

    expect(Marksheet::titleWidth($orientation))->toBe($expected);
})->with([
    'too wide for portrait' => ['100', Marksheet::MAX_PORTRAIT_TITLE_WIDTH, MarksheetOrientation::Portrait],
    'too narrow' => ['10', Marksheet::MIN_TITLE_WIDTH],
    'too wide' => ['500', Marksheet::MAX_TITLE_WIDTH],
    'empty' => ['', Marksheet::DEFAULT_TITLE_WIDTH],
]);

it('puts a small grade scale on the right from the top, before the student column, with a rounded title box', function () {
    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<div class="top-section">\s*<div class="grade-col">\s*<table class="grade-scale">.*?<\/table>\s*<\/div>\s*<div class="student-col">/s')
        ->and($html)->toMatch('/table\.grade-scale td \{[^}]*font-size: 8px/')
        ->and($html)->toContain('Letter Grade', 'Marks Interval', 'Grade Point')
        ->and($html)->toMatch('/\.title \{[^}]*border-radius/');
});

it('prints a boy or girl silhouette when the student has no photo', function (Gender $gender, string $placeholder) {
    $html = renderPhotoTestMarksheet(null, $gender);

    expect($html)->toMatch('/<div class="photo-col">\s*<img class="photo" src="[^"]*'.preg_quote($placeholder, '/').'"/');
})->with([
    'male' => [Gender::Male, 'student-male.svg'],
    'female' => [Gender::Female, 'student-female.svg'],
    'other' => [Gender::Other, 'student-male.svg'],
]);

it('prints the uploaded photo, not the silhouette, when the student has one', function () {
    $html = renderPhotoTestMarksheet(storePhotoTestImage('photo.jpg', 'student-profiles/photos'), Gender::Female);

    expect($html)->not->toContain('student-female.svg', 'student-male.svg');
});

it('prints class and roll no side by side in the student details', function () {
    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<td class="label">Class<\/td>\s*<td\s*>Class One<\/td>\s*<td class="label">Roll No<\/td>\s*<td\s*>01<\/td>/');
});

it('prints the student photo on the compact admit card, or a box to paste one', function (bool $hasPhoto) {
    [, $exam, $student] = makePhotoTestStudent($hasPhoto ? storePhotoTestImage('photo.jpg', 'student-profiles/photos') : null);
    $admitCard = AdmitCard::create(['student_id' => $student->id, 'exam_id' => $exam->id, 'page_size' => 'A4', 'design' => AdmitCardDesign::Compact]);

    $html = view(AdmitCardDesign::Compact->view(), ['admitCard' => $admitCard])->render();

    expect($html)->toContain('class="acc-photo-cell"');

    if ($hasPhoto) {
        expect($html)->toContain('alt="Photo"')->not->toContain('class="acc-photo-placeholder"');
    } else {
        expect($html)->toContain('class="acc-photo-placeholder"')->not->toContain('alt="Photo"');
    }
})->with([
    'with a photo' => [true],
    'without a photo' => [false],
]);

it('prints a full marks column after the subject, then CQ, mcq and marks', function () {
    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/>Subject<\/th>\s*<th[^>]*>Full Marks<\/th>\s*<th[^>]*>CQ<\/th>\s*<th[^>]*>MCQ<\/th>\s*<th[^>]*>Marks<\/th>\s*<th[^>]*>Best<\/th>\s*<th[^>]*>Grade<\/th>\s*<th[^>]*>GP<\/th>/')
        ->and($html)->toMatch('/<td[^>]*>Bangla<\/td>\s*<td[^>]*>100<\/td>\s*<td[^>]*>80<\/td>\s*<td[^>]*>-<\/td>/');
});

it('prints CQ, not Written, in a Bengali marksheet too', function () {
    app()->setLocale('bn');

    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<th[^>]*>CQ<\/th>/')
        ->not->toContain('Written')
        ->not->toContain('লিখিত');
});

it('prints the result publish date under the academic transcript table, or nothing with the setting off', function () {
    $html = renderPhotoTestMarksheet(null);

    expect($html)->toMatch('/<table class="summary">.*?<\/table>\s*<div class="result-published">Result Published: '.now()->format('j F Y').'<\/div>/s')
        ->and($html)->toMatch('/<htmlpagefooter name="marksheetFooter">\s*<table class="signatures">/');

    SchoolSetting::set(Exam::SHOW_RESULT_PUBLISHED_DATE_SETTING, '0');

    expect(renderPhotoTestMarksheet(null))->not->toContain('Result Published');
});
