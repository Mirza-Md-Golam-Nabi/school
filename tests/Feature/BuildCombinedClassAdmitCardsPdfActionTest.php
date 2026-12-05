<?php

use App\Actions\BuildCombinedClassAdmitCardsPdfAction;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\SchoolSetting;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\PdfImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

function makeCombinedAdmitCardTestStudent(int $classId, int $rollNo): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => $rollNo,
        'current_class_id' => $classId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeCombinedAdmitCardTestExam(int $classId): Exam
{
    $examType = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);

    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $classId,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'is_published' => true,
    ]);
}

it('combines only already-generated admit cards for the given class and exam, ten per page', function () {
    $class = Classes::create(['name' => 'Combined Admit Class', 'order' => 1]);
    $exam = makeCombinedAdmitCardTestExam($class->id);

    foreach (range(1, 11) as $rollNo) {
        $student = makeCombinedAdmitCardTestStudent($class->id, $rollNo);
        AdmitCard::create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'is_generated' => true,
            'page_size' => 'A4',
        ]);
    }

    // Has an admit card row but it was never generated - must be excluded.
    $notGenerated = makeCombinedAdmitCardTestStudent($class->id, 12);
    AdmitCard::create([
        'student_id' => $notGenerated->id,
        'exam_id' => $exam->id,
        'is_generated' => false,
        'page_size' => 'A4',
    ]);

    $pdf = app(BuildCombinedClassAdmitCardsPdfAction::class)->handle($class, $exam);

    expect($pdf)->toStartWith('%PDF');

    // 11 generated cards, 10 per page => 2 pages.
    $pageCount = preg_match_all('/\/Type\s*\/Page[^s]/', $pdf);
    expect($pageCount)->toBe(2);
});

it('fills every A4 page with eight full admit cards instead of six then two', function () {
    SchoolSetting::set('school_name', 'ZHS Coaching Center');
    SchoolSetting::set('school_address', 'Rupdia Bazar, Rupdia, Jashore');
    SchoolSetting::set('school_established_year', '2010');
    $class = Classes::create(['name' => 'Class 10', 'order' => 10]);
    $group = Group::create(['name' => 'Science', 'is_active' => true]);
    $exam = makeCombinedAdmitCardTestExam($class->id);

    foreach (range(1, 24) as $rollNo) {
        $student = makeCombinedAdmitCardTestStudent($class->id, $rollNo);
        $student->update(['group_id' => $group->id]);
        AdmitCard::create(['student_id' => $student->id, 'exam_id' => $exam->id, 'is_generated' => true, 'page_size' => 'A4']);
    }

    $pdf = app(BuildCombinedClassAdmitCardsPdfAction::class)->handle($class, $exam);

    expect(preg_match_all('/\/Type\s*\/Page[^s]/', $pdf))->toBe(3);
});

it('draws the top cut line only on the first row of a page and shows a photo box when there is no photo', function () {
    $class = Classes::create(['name' => 'Combined Admit Class Lines', 'order' => 1]);
    $exam = makeCombinedAdmitCardTestExam($class->id);
    $admitCard = AdmitCard::create([
        'student_id' => makeCombinedAdmitCardTestStudent($class->id, 1)->id,
        'exam_id' => $exam->id,
        'page_size' => 'A4',
    ]);

    $firstRow = view('documents.admit-card-sheet', ['admitCards' => collect([$admitCard]), 'isFirstRowOnPage' => true])->render();
    $laterRow = view('documents.admit-card-sheet', ['admitCards' => collect([$admitCard]), 'isFirstRowOnPage' => false])->render();

    expect($firstRow)->toContain('class="cell first-row"', 'photo-placeholder')
        ->and($laterRow)->not->toContain('class="cell first-row"');
});

it('excludes generated admit cards belonging to a different class', function () {
    $class = Classes::create(['name' => 'Combined Admit Class A', 'order' => 1]);
    $otherClass = Classes::create(['name' => 'Combined Admit Class B', 'order' => 2]);
    $exam = makeCombinedAdmitCardTestExam($class->id);

    $inClass = makeCombinedAdmitCardTestStudent($class->id, 1);
    AdmitCard::create([
        'student_id' => $inClass->id,
        'exam_id' => $exam->id,
        'is_generated' => true,
        'page_size' => 'A4',
    ]);

    $otherStudent = makeCombinedAdmitCardTestStudent($otherClass->id, 1);
    AdmitCard::create([
        'student_id' => $otherStudent->id,
        'exam_id' => $exam->id,
        'is_generated' => true,
        'page_size' => 'A4',
    ]);

    $pdf = app(BuildCombinedClassAdmitCardsPdfAction::class)->handle($class, $exam);

    $pageCount = preg_match_all('/\/Type\s*\/Page[^s]/', $pdf);
    expect($pageCount)->toBe(1);
});

it('embeds large student photos once each as cached thumbnails rather than base64', function () {
    Storage::fake('public');
    Storage::fake('local');

    $class = Classes::create(['name' => 'Combined Admit Class Photos', 'order' => 1]);
    $exam = makeCombinedAdmitCardTestExam($class->id);

    foreach (range(1, 3) as $rollNo) {
        $student = makeCombinedAdmitCardTestStudent($class->id, $rollNo);
        $student->update([
            'photo' => UploadedFile::fake()->image("student-{$rollNo}.jpg", 3000, 4000)->store('student-profiles/photos', 'public'),
        ]);
        AdmitCard::create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'is_generated' => true,
            'page_size' => 'A4',
        ]);
    }

    $pdf = app(BuildCombinedClassAdmitCardsPdfAction::class)->handle($class, $exam);

    expect($pdf)->toStartWith('%PDF')
        ->and(preg_match_all('/\/Subtype\s*\/Image/', $pdf))->toBe(3)
        ->and(Storage::disk('local')->files(PdfImage::CACHE_DIRECTORY))->toHaveCount(3);
});

it('aborts with 404 when no admit card has been generated yet for the class and exam', function () {
    $class = Classes::create(['name' => 'Combined Admit Class Empty', 'order' => 1]);
    $exam = makeCombinedAdmitCardTestExam($class->id);

    expect(fn () => app(BuildCombinedClassAdmitCardsPdfAction::class)->handle($class, $exam))
        ->toThrow(NotFoundHttpException::class);
});

it('streams the combined pdf as a download through the http route', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $class = Classes::create(['name' => 'Combined Admit Class Route', 'order' => 1]);
    $exam = makeCombinedAdmitCardTestExam($class->id);

    $student = makeCombinedAdmitCardTestStudent($class->id, 1);
    AdmitCard::create([
        'student_id' => $student->id,
        'exam_id' => $exam->id,
        'is_generated' => true,
        'page_size' => 'A4',
    ]);

    $response = $this->actingAs($admin)->get(route('admit-cards.class.download', ['class' => $class->id, 'exam' => $exam->id]));

    $response->assertStatus(Response::HTTP_OK);
    $response->assertHeader('Content-Type', 'application/pdf');
});
