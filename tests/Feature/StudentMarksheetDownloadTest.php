<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Pages\SchoolSettings;
use App\Filament\Student\Resources\ExamResults\Pages\ListExamResults;
use App\Filament\Student\Resources\ExamResults\Pages\ViewExamResult;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\SchoolSetting;
use App\Models\StudentClassHistory;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Filament::setCurrentPanel('student');
});

function makeDownloadTestStudent(Classes $class, ?int $sessionYear = null): StudentProfile
{
    $user = User::factory()->create(['user_type' => UserType::Student, 'is_active' => true]);

    return StudentProfile::create([
        'user_id' => $user->id,
        'roll_no' => random_int(1, 999),
        'current_class_id' => $class->id,
        'session_year' => $sessionYear ?? now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeDownloadTestExam(Classes $class, bool $published = true, ?int $sessionYear = null): Exam
{
    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual '.Str::random(4), 'is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => $sessionYear ?? now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => $published,
    ]);

    return $exam;
}

function makeDownloadTestMarksheet(StudentProfile $student, Exam $exam, bool $generated = true): Marksheet
{
    $path = "documents/marksheets/test-{$student->id}-{$exam->id}.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 test');

    StudentMeritRanking::create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'class_id' => $exam->class_id,
        'total_marks' => 80,
        'gpa' => 4.0,
    ]);

    return Marksheet::create([
        'student_id' => $student->id,
        'exam_id' => $exam->id,
        'is_generated' => $generated,
        'file_path' => $path,
    ]);
}

function makeDownloadTestClass(int $order = 9): Classes
{
    return Classes::create(['name' => 'Class '.$order, 'order' => $order, 'is_active' => true]);
}

it('lets a student download their own generated marksheet as an attachment and logs it', function () {
    $class = makeDownloadTestClass();
    $student = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class);
    $marksheet = makeDownloadTestMarksheet($student, $exam);

    $response = $this->actingAs($student->user)
        ->get(route('marksheets.student.download', ['exam' => $exam]));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toStartWith('attachment;')
        ->and($response->streamedContent())->toBe('%PDF-1.4 test');

    $log = Activity::where('log_name', 'marksheet_download')->sole();
    expect($log->subject_id)->toBe($marksheet->id)
        ->and($log->causer_id)->toBe($student->user->id)
        ->and($log->event)->toBe('downloaded');
});

it('404s when the exam result is not published', function () {
    $class = makeDownloadTestClass();
    $student = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class, published: false);
    makeDownloadTestMarksheet($student, $exam);

    $this->actingAs($student->user)
        ->get(route('marksheets.student.download', ['exam' => $exam]))
        ->assertNotFound();
});

it('404s when the marksheet is not generated or is outdated', function () {
    $class = makeDownloadTestClass();
    $student = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class);
    makeDownloadTestMarksheet($student, $exam, generated: false);

    $this->actingAs($student->user)
        ->get(route('marksheets.student.download', ['exam' => $exam]))
        ->assertNotFound();

    expect(Activity::where('log_name', 'marksheet_download')->exists())->toBeFalse();
});

it('404s when the school has switched student downloads off', function () {
    $class = makeDownloadTestClass();
    $student = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class);
    makeDownloadTestMarksheet($student, $exam);

    SchoolSetting::set(Marksheet::STUDENT_DOWNLOAD_SETTING, '0');

    $this->actingAs($student->user)
        ->get(route('marksheets.student.download', ['exam' => $exam]))
        ->assertNotFound();
});

it('never serves another student their classmate\'s marksheet', function () {
    $class = makeDownloadTestClass();
    $owner = makeDownloadTestStudent($class);
    $classmate = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class);
    makeDownloadTestMarksheet($owner, $exam);

    $this->actingAs($classmate->user)
        ->get(route('marksheets.student.download', ['exam' => $exam]))
        ->assertNotFound();
});

it('does not let a student download a marksheet of a past class', function () {
    $oldClass = makeDownloadTestClass(8);
    $newClass = makeDownloadTestClass(9);
    $student = makeDownloadTestStudent($oldClass, now()->year - 1);
    $oldExam = makeDownloadTestExam($oldClass, sessionYear: now()->year - 1);
    makeDownloadTestMarksheet($student, $oldExam);

    $student->update(['current_class_id' => $newClass->id, 'session_year' => now()->year]);

    $this->actingAs($student->user)
        ->get(route('marksheets.student.download', ['exam' => $oldExam]))
        ->assertNotFound();
});

it('shows the Download Marksheet button only when the marksheet is ready', function () {
    $class = makeDownloadTestClass();
    $student = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class);
    $marksheet = makeDownloadTestMarksheet($student, $exam, generated: false);

    $this->actingAs($student->user);

    Livewire::test(ViewExamResult::class, ['record' => $exam])
        ->assertActionHidden('downloadMarksheet')
        ->assertActionVisible('marksheetNotReady');

    $marksheet->update(['is_generated' => true]);

    Livewire::test(ViewExamResult::class, ['record' => $exam])
        ->assertActionVisible('downloadMarksheet')
        ->assertActionHidden('marksheetNotReady');

    Livewire::test(ListExamResults::class)
        ->assertActionVisible(TestAction::make('downloadMarksheet')->table($exam));

    SchoolSetting::set(Marksheet::STUDENT_DOWNLOAD_SETTING, '0');

    Livewire::test(ViewExamResult::class, ['record' => $exam])
        ->assertActionHidden('downloadMarksheet')
        ->assertActionHidden('marksheetNotReady');
});

it('404s when a student opens the result page of another class\'s exam', function () {
    $myClass = makeDownloadTestClass(9);
    $otherClass = makeDownloadTestClass(10);
    $student = makeDownloadTestStudent($myClass);
    $otherExam = makeDownloadTestExam($otherClass);

    $this->actingAs($student->user);

    Livewire::test(ViewExamResult::class, ['record' => $otherExam])
        ->assertNotFound();
});

it('404s when a student opens an unpublished exam of their own class', function () {
    $class = makeDownloadTestClass();
    $student = makeDownloadTestStudent($class);
    $exam = makeDownloadTestExam($class, published: false);

    $this->actingAs($student->user);

    Livewire::test(ViewExamResult::class, ['record' => $exam])
        ->assertNotFound();
});

it('still opens the result page of a past class from the student\'s own history', function () {
    $oldClass = makeDownloadTestClass(8);
    $newClass = makeDownloadTestClass(9);
    $student = makeDownloadTestStudent($newClass);
    $oldExam = makeDownloadTestExam($oldClass, sessionYear: now()->year - 1);

    StudentClassHistory::create([
        'student_id' => $student->id,
        'class_id' => $oldClass->id,
        'session_year' => now()->year - 1,
        'roll_no' => 5,
        'status' => 'promoted',
    ]);

    $this->actingAs($student->user);

    Livewire::test(ViewExamResult::class, ['record' => $oldExam])
        ->assertOk()
        ->assertActionHidden('downloadMarksheet')
        ->assertActionHidden('marksheetNotReady');
});

it('allows student downloads by default and lets the school switch them off', function () {
    Filament::setCurrentPanel('admin');
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($admin);

    expect(Marksheet::studentsCanDownload())->toBeTrue();

    Livewire::test(SchoolSettings::class)
        ->assertSchemaStateSet([Marksheet::STUDENT_DOWNLOAD_SETTING => true])
        ->fillForm([
            'school_name' => 'Test School',
            Marksheet::STUDENT_DOWNLOAD_SETTING => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SchoolSetting::get(Marksheet::STUDENT_DOWNLOAD_SETTING))->toBe('0')
        ->and(Marksheet::studentsCanDownload())->toBeFalse();
});
