<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\EnterStudentMarks as AdminEnterStudentMarks;
use App\Filament\Teacher\Pages\EnterStudentMarks as TeacherEnterStudentMarks;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array{class: Classes, exam: Exam, subject: Subject, student: StudentProfile}
 */
function setUpMarksDraftScenario(): array
{
    $class = Classes::create(['name' => 'Class Draft', 'order' => 1, 'is_active' => true]);

    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);

    $subject = Subject::create(['name' => 'Physics', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'mcq_total' => 10,
        'written_total' => 20,
        'total_marks' => 30,
        'pass_mark' => 12,
    ]);

    $student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);

    return compact('class', 'exam', 'subject', 'student');
}

/**
 * @param  array{class: Classes, exam: Exam, subject: Subject, student: StudentProfile}  $scenario
 * @return array<string, int>
 */
function marksDraftPageParams(array $scenario): array
{
    return [
        'examId' => $scenario['exam']->id,
        'subjectId' => $scenario['subject']->id,
        'classId' => $scenario['class']->id,
    ];
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($this->admin);
});

it('keys the browser draft by user, exam, subject and class and marks every box for it', function () {
    $scenario = setUpMarksDraftScenario();
    $studentId = $scenario['student']->id;

    Livewire::test(AdminEnterStudentMarks::class, marksDraftPageParams($scenario))
        ->assertSeeHtml('window.marksEntryDraft')
        ->assertSeeHtml("marksEntryDraft('{$this->admin->id}:{$scenario['exam']->id}:{$scenario['subject']->id}:{$scenario['class']->id}')")
        ->assertSeeHtml("data-draft-field=\"marks.{$studentId}.mcq_marks\"")
        ->assertSeeHtml("data-draft-field=\"marks.{$studentId}.written_marks\"")
        ->assertSeeHtml("data-draft-field=\"marks.{$studentId}.is_absent\"")
        ->assertSeeHtml('x-on:click="confirmLeave($event)"')
        ->assertSee('খসড়া ফিরিয়ে আনুন')
        ->assertSee('খসড়া মুছে ফেলুন');
});

it('tells the browser to clear the draft once the marks are saved (admin)', function () {
    $scenario = setUpMarksDraftScenario();

    Livewire::test(AdminEnterStudentMarks::class, marksDraftPageParams($scenario))
        ->set("marks.{$scenario['student']->id}.mcq_marks", 8)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('marks-saved');
});

it('keeps the draft when the save fails validation', function () {
    $scenario = setUpMarksDraftScenario();

    Livewire::test(AdminEnterStudentMarks::class, marksDraftPageParams($scenario))
        ->set("marks.{$scenario['student']->id}.mcq_marks", 12)
        ->call('save')
        ->assertHasErrors("marks.{$scenario['student']->id}.mcq_marks")
        ->assertNotDispatched('marks-saved');
});

it('tells the browser to clear the draft once the marks are saved (teacher)', function () {
    Filament::setCurrentPanel('teacher');

    $scenario = setUpMarksDraftScenario();

    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    TeacherSubject::create([
        'teacher_id' => $teacher->id,
        'class_id' => $scenario['class']->id,
        'subject_id' => $scenario['subject']->id,
        'session_year' => $scenario['exam']->session_year,
    ]);

    $this->actingAs($teacher->user);

    Livewire::test(TeacherEnterStudentMarks::class, marksDraftPageParams($scenario))
        ->assertSeeHtml("marksEntryDraft('{$teacher->user_id}:{$scenario['exam']->id}:{$scenario['subject']->id}:{$scenario['class']->id}')")
        ->set("marks.{$scenario['student']->id}.written_marks", 15)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('marks-saved');
});
