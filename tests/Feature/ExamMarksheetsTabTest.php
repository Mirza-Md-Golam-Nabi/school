<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\MarksheetBundleType;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\MarksheetsRelationManager;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Marksheet Tab Class', 'order' => 1, 'is_active' => true]);

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
    ]);
});

function examMarksheetsTabStudent(int $classId, int $rollNo): StudentProfile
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

function examMarksheetsTabTeacher(?Classes $classTeacherOf = null): User
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $user->assignRole(UserType::Teacher->roleName());

    $teacher = TeacherProfile::create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    $classTeacherOf?->update(['class_teacher_id' => $teacher->id]);

    return $user;
}

it('lists only the open exam\'s marksheets on the admin panel', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $otherExam = $this->exam->replicate();
    $otherExam->save();

    $student = examMarksheetsTabStudent($this->class->id, 1);
    $ownMarksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $this->exam->id]);
    $otherMarksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $otherExam->id]);

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->assertOk()
        ->assertCanSeeTableRecords([$ownMarksheet])
        ->assertCanNotSeeTableRecords([$otherMarksheet])
        ->assertTableColumnHidden('exam.examType.name');
});

it('generates the open exam\'s marksheets without asking for the exam', function () {
    Queue::fake();
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $student = examMarksheetsTabStudent($this->class->id, 1);
    StudentMeritRanking::create(['exam_id' => $this->exam->id, 'student_id' => $student->id, 'class_id' => $this->class->id, 'total_marks' => 80, 'gpa' => 4.0, 'class_rank' => 1]);

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->callAction(TestAction::make('generateMarksheets')->table(), ['subjectLanguage' => 'en', 'orientation' => 'P'])
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Marksheet::where('exam_id', $this->exam->id)->where('student_id', $student->id)->exists())->toBeTrue();
});

it('downloads the open exam\'s stored bundle', function () {
    Storage::fake('local');
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Storage::disk('local')->put('documents/marksheets/tab-bundle-all.pdf', '%PDF-stored');

    MarksheetBundle::create([
        'exam_id' => $this->exam->id,
        'type' => MarksheetBundleType::All,
        'subject_language' => 'en',
        'file_path' => 'documents/marksheets/tab-bundle-all.pdf',
        'student_count' => 3,
        'is_generated' => true,
    ]);

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
        ->mountAction(TestAction::make('downloadMarksheets')->table())
        ->setActionData(['pattern' => MarksheetBundleType::All->value, 'subjectLanguage' => 'en'])
        ->callMountedAction()
        ->assertFileDownloaded('marksheets-Marksheet-Tab-Class-Half-Yearly-'.now()->year.'.pdf', '%PDF-stored');
});

it('shows the tab to the class teacher on the teacher panel only', function () {
    Filament::setCurrentPanel('teacher');

    $this->actingAs(examMarksheetsTabTeacher($this->class));
    expect(MarksheetsRelationManager::canViewForRecord($this->exam, ViewExam::class))->toBeTrue();

    $this->actingAs(examMarksheetsTabTeacher());
    expect(MarksheetsRelationManager::canViewForRecord($this->exam, ViewExam::class))->toBeFalse();
});

it('lets the class teacher open a student\'s marksheet pdf but not another teacher', function () {
    Storage::fake('local');
    Storage::disk('local')->put('documents/marksheets/one.pdf', '%PDF-one');

    $student = examMarksheetsTabStudent($this->class->id, 1);
    $marksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $this->exam->id]);
    $marksheet->update(['is_generated' => true, 'file_path' => 'documents/marksheets/one.pdf']);

    $this->actingAs(examMarksheetsTabTeacher($this->class))
        ->get(route('marksheets.view', $marksheet))
        ->assertOk();

    $this->actingAs(examMarksheetsTabTeacher())
        ->get(route('marksheets.view', $marksheet))
        ->assertForbidden();
});

it('gives the class teacher the generate and download buttons on the teacher panel', function () {
    Filament::setCurrentPanel('teacher');
    $this->actingAs(examMarksheetsTabTeacher($this->class));

    $student = examMarksheetsTabStudent($this->class->id, 1);
    $marksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $this->exam->id]);

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertOk()
        ->assertCanSeeTableRecords([$marksheet])
        ->assertActionVisible(TestAction::make('generateMarksheets')->table())
        ->assertActionVisible(TestAction::make('downloadMarksheets')->table());
});
