<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\MergedAbsentRule;
use App\Enums\MergedComponentPassRule;
use App\Enums\MergedPassRule;
use App\Enums\ResultRounding;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\RelationManagers\ExamReportRelationManager;
use App\Filament\Resources\Exams\RelationManagers\MeritRankingsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\ScheduleRelationManager;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\SubjectMergesRelationManager;
use App\Filament\Resources\Exams\RelationManagers\TabulationSheetRelationManager;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSubjectMerge;
use App\Models\ExamType;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');

    $this->class = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);

    $makeSubject = function (string $name): Subject {
        $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
        $subject->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);

        return $subject;
    };

    $this->banglaFirst = $makeSubject('Bangla 1st Paper');
    $this->banglaSecond = $makeSubject('Bangla 2nd Paper');

    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => '2026-03-01',
        'end_date' => '2026-03-15',
        'is_published' => false,
    ]);
});

/**
 * A teacher teaching Bangla 1st Paper in the class, so the exam is in their
 * Exams list; made the class teacher when asked.
 */
function classTeacherTabsTeacher(Classes $class, Subject $subject, bool $isClassTeacher): TeacherProfile
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $user->assignRole(UserType::Teacher->roleName());

    $teacher = TeacherProfile::create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);

    TeacherSubject::create([
        'teacher_id' => $teacher->id,
        'class_id' => $class->id,
        'subject_id' => $subject->id,
        'session_year' => now()->year,
    ]);

    if ($isClassTeacher) {
        $class->update(['class_teacher_id' => $teacher->id]);
    }

    return $teacher;
}

it('shows the class teacher the Exam Schedule, Merged Subjects, Tabulation Sheet and Exam Report tabs', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: true);
    $this->actingAs($teacher->user);

    foreach ([ScheduleRelationManager::class, SubjectMergesRelationManager::class, TabulationSheetRelationManager::class, ExamReportRelationManager::class] as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, ViewExam::class))->toBeTrue();
    }
});

it('hides those tabs from a teacher who only teaches a subject in the class', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: false);
    $this->actingAs($teacher->user);

    foreach ([ScheduleRelationManager::class, SubjectMergesRelationManager::class, TabulationSheetRelationManager::class, ExamReportRelationManager::class] as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, ViewExam::class))->toBeFalse();
    }

    expect(SubjectConfigsRelationManager::canViewForRecord($this->exam, ViewExam::class))->toBeTrue()
        ->and(MeritRankingsRelationManager::canViewForRecord($this->exam, ViewExam::class))->toBeFalse();
});

it('keeps the tabs for an admin on the admin panel', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    foreach ([ScheduleRelationManager::class, SubjectMergesRelationManager::class, TabulationSheetRelationManager::class, ExamReportRelationManager::class] as $relationManager) {
        expect($relationManager::canViewForRecord($this->exam, EditExam::class))->toBeTrue();
    }
});

it('lets the class teacher schedule a subject from the teacher panel', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: true);
    $this->actingAs($teacher->user);

    Livewire::test(ScheduleRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertActionVisible(TestAction::make(CreateAction::class)->table())
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'subject_id' => $this->banglaSecond->id,
            'exam_date' => '2026-03-05',
        ])
        ->assertHasNoFormErrors();

    assertDatabaseHas(ExamSchedule::class, [
        'exam_id' => $this->exam->id,
        'subject_id' => $this->banglaSecond->id,
        'exam_date' => '2026-03-05',
    ]);
});

it('lets the class teacher merge subjects for the exam from the teacher panel', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: true);
    $this->actingAs($teacher->user);

    Livewire::test(SubjectMergesRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'name' => 'Bangla',
            'first_subject_id' => $this->banglaFirst->id,
            'second_subject_id' => $this->banglaSecond->id,
            'pass_rule' => MergedPassRule::EachPaper->value,
            'component_pass_rule' => MergedComponentPassRule::EachPaper->value,
            'absent_rule' => MergedAbsentRule::Fail->value,
            'rounding' => ResultRounding::Down->value,
        ])
        ->assertHasNoFormErrors();

    assertDatabaseHas(ExamSubjectMerge::class, ['exam_id' => $this->exam->id, 'first_subject_id' => $this->banglaFirst->id]);
    expect($this->exam->fresh()->has_custom_subject_merges)->toBeTrue();
});

it('still locks the merges on the teacher panel once the result is published', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: true);
    $this->actingAs($teacher->user);
    $this->exam->update(['is_published' => true]);

    Livewire::test(SubjectMergesRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertActionHidden(TestAction::make(CreateAction::class)->table())
        ->assertActionHidden(TestAction::make('applyClassDefault')->table());
});

it('lets the class teacher download the exam schedule PDF', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: true);
    ExamSchedule::create(['exam_id' => $this->exam->id, 'subject_id' => $this->banglaFirst->id, 'exam_date' => '2026-03-02']);

    $response = $this->actingAs($teacher->user)->get(route('exams.schedule.download', ['exam' => $this->exam]));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf');
});

it('forbids the exam PDFs to a teacher who is not the class teacher', function (string $routeName) {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: false);

    $this->actingAs($teacher->user)
        ->get(route($routeName, ['exam' => $this->exam]))
        ->assertForbidden();
})->with(['exams.schedule.download', 'exams.tabulation-sheet.download', 'exams.result-report.download']);

it('forbids another class\'s exam PDFs to a class teacher', function () {
    $teacher = classTeacherTabsTeacher($this->class, $this->banglaFirst, isClassTeacher: true);
    $otherClass = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $otherExam = $this->exam->replicate();
    $otherExam->class_id = $otherClass->id;
    $otherExam->save();

    $this->actingAs($teacher->user)
        ->get(route('exams.tabulation-sheet.download', ['exam' => $otherExam]))
        ->assertForbidden();
});
