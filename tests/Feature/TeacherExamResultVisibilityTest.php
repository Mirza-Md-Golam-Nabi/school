<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\ExamReportRelationManager;
use App\Filament\Resources\Exams\RelationManagers\MarksheetsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\MeritRankingsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\ScheduleRelationManager;
use App\Filament\Resources\Exams\RelationManagers\TabulationSheetRelationManager;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');

    $this->class = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true]);

    $this->subject = Subject::create(['name' => 'Mathematics', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $this->subject->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-15',
        'is_published' => false,
    ]);

    $this->resultTabs = [
        MeritRankingsRelationManager::class,
        TabulationSheetRelationManager::class,
        ExamReportRelationManager::class,
        MarksheetsRelationManager::class,
    ];
});

/**
 * A teacher; teaching a subject in the class and / or its class teacher when asked.
 */
function resultVisibilityTeacher(Classes $class, ?Subject $teaches = null, bool $isClassTeacher = false): User
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $user->assignRole(UserType::Teacher->roleName());

    $teacher = TeacherProfile::create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    if ($teaches) {
        TeacherSubject::create([
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => $teaches->id,
            'session_year' => now()->year,
        ]);
    }

    if ($isClassTeacher) {
        $class->update(['class_teacher_id' => $teacher->id]);
    }

    return $user;
}

function resultVisibilityMarksheet(Exam $exam): Marksheet
{
    Storage::fake('local');
    Storage::disk('local')->put('documents/marksheets/visibility.pdf', '%PDF-one');

    $student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $exam->class_id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);

    $marksheet = Marksheet::create(['student_id' => $student->id, 'exam_id' => $exam->id]);
    $marksheet->update(['is_generated' => true, 'file_path' => 'documents/marksheets/visibility.pdf']);

    return $marksheet;
}

it('shows the class teacher every result tab before the result is published', function () {
    $this->actingAs(resultVisibilityTeacher($this->class, isClassTeacher: true));

    foreach ($this->resultTabs as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, ViewExam::class))->toBeTrue();
    }
});

it('hides every result tab from the class\'s other teachers until the result is published', function () {
    $this->actingAs(resultVisibilityTeacher($this->class, teaches: $this->subject));

    foreach ($this->resultTabs as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, ViewExam::class))->toBeFalse();
    }
});

it('shows every result tab to the class\'s other teachers once the result is published', function () {
    $this->exam->update(['is_published' => true]);
    $this->actingAs(resultVisibilityTeacher($this->class, teaches: $this->subject));

    foreach ($this->resultTabs as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, ViewExam::class))->toBeTrue();
    }

    expect(ScheduleRelationManager::canViewForRecord($this->exam, ViewExam::class))->toBeFalse();
});

it('keeps a published result hidden from a teacher who does not teach the class', function () {
    $this->exam->update(['is_published' => true]);
    $this->actingAs(resultVisibilityTeacher($this->class));

    foreach ($this->resultTabs as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, ViewExam::class))->toBeFalse();
    }
});

it('keeps every result tab on the admin panel whether published or not', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    foreach ($this->resultTabs as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, EditExam::class))->toBeTrue();
    }
});

it('lets the class\'s other teachers only view a published result\'s marksheets', function () {
    $this->exam->update(['is_published' => true]);
    $marksheet = resultVisibilityMarksheet($this->exam);
    $this->actingAs(resultVisibilityTeacher($this->class, teaches: $this->subject));

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertOk()
        ->assertCanSeeTableRecords([$marksheet])
        ->assertActionHidden(TestAction::make('generateMarksheets')->table())
        ->assertActionVisible(TestAction::make('downloadMarksheets')->table())
        ->assertActionHidden(TestAction::make('regenerate')->table($marksheet));
});

it('keeps the generate and regenerate buttons for the class teacher', function () {
    $marksheet = resultVisibilityMarksheet($this->exam);
    $this->actingAs(resultVisibilityTeacher($this->class, isClassTeacher: true));

    Livewire::test(MarksheetsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertActionVisible(TestAction::make('generateMarksheets')->table())
        ->assertActionVisible(TestAction::make('regenerate')->table($marksheet));
});

it('opens a student\'s marksheet pdf to the class\'s other teachers only once published', function () {
    $marksheet = resultVisibilityMarksheet($this->exam);
    $teacher = resultVisibilityTeacher($this->class, teaches: $this->subject);

    $this->actingAs($teacher)->get(route('marksheets.view', $marksheet))->assertForbidden();

    $this->exam->update(['is_published' => true]);

    $this->actingAs($teacher)->get(route('marksheets.view', $marksheet))->assertOk();
});

it('forbids the tabulation sheet and exam report pdfs to the class\'s other teachers until published', function (string $routeName) {
    $teacher = resultVisibilityTeacher($this->class, teaches: $this->subject);

    $this->actingAs($teacher)->get(route($routeName, ['exam' => $this->exam]))->assertForbidden();
})->with(['exams.tabulation-sheet.download', 'exams.result-report.download']);

it('lets the class\'s other teachers download the tabulation sheet and exam report pdfs once published', function () {
    $teacher = resultVisibilityTeacher($this->class, teaches: $this->subject);
    $this->exam->update(['is_published' => true]);

    expect($teacher->can('download-exam-results', $this->exam))->toBeTrue()
        ->and($teacher->can('download-exam-documents', $this->exam))->toBeFalse();

    $student = resultVisibilityMarksheet($this->exam)->student;
    StudentMeritRanking::create(['exam_id' => $this->exam->id, 'student_id' => $student->id, 'class_id' => $this->class->id, 'total_marks' => 80, 'gpa' => 4.0, 'class_rank' => 1]);

    $response = $this->actingAs($teacher)->get(route('exams.tabulation-sheet.download', ['exam' => $this->exam]));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
});

it('still keeps the schedule pdf with the class teacher after publishing', function () {
    $this->exam->update(['is_published' => true]);

    $this->actingAs(resultVisibilityTeacher($this->class, teaches: $this->subject))
        ->get(route('exams.schedule.download', ['exam' => $this->exam]))
        ->assertForbidden();
});
