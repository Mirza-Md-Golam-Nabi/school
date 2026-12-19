<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Permissions\AcademicPermission;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Filament\Teacher\Pages\EnterStudentMarks;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function allMarksEditTeacher(): TeacherProfile
{
    $user = User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]);
    $user->assignRole(UserType::Teacher->roleName());

    return TeacherProfile::create(['user_id' => $user->id, 'gender' => Gender::Male, 'status' => EmploymentStatus::Active]);
}

/**
 * A class with one subject and an exam that has that subject.
 *
 * @return array{class: Classes, subject: Subject, exam: Exam}
 */
function allMarksEditClass(string $name, ?TeacherProfile $classTeacher = null): array
{
    $class = Classes::create(['name' => $name, 'order' => 1, 'is_active' => true, 'class_teacher_id' => $classTeacher?->id]);

    $subject = Subject::create(['name' => "Subject of {$name}", 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => "Exam of {$name}", 'is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);
    $exam->subjectConfigs()->create(['subject_id' => $subject->id, 'total_marks' => 100, 'pass_mark' => 33, 'written_total' => 100]);

    return compact('class', 'subject', 'exam');
}

function allMarksEditPage(Exam $exam, Subject $subject, Classes $class): TestResponse
{
    return test()->get(route('filament.teacher.pages.enter-student-marks').'?'.http_build_query([
        'examId' => $exam->id,
        'subjectId' => $subject->id,
        'classId' => $class->id,
    ]));
}

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    Filament::setCurrentPanel('teacher');

    $this->classTeacher = allMarksEditTeacher();
    ['class' => $this->class, 'subject' => $this->subject, 'exam' => $this->exam] = allMarksEditClass('Class 9', $this->classTeacher);
});

it('gives the teacher role the permission by default', function () {
    expect(Role::findByName(UserType::Teacher->roleName(), 'web')->hasPermissionTo(AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value))->toBeTrue();
});

it('keeps a class teacher out of subjects they do not teach once the admin takes the permission away', function () {
    Role::findByName(UserType::Teacher->roleName(), 'web')->revokePermissionTo(AcademicPermission::CLASS_TEACHER_EDIT_ALL_MARKS->value);
    // Seeding again, as every deploy does, must not give it back.
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);

    $this->actingAs($this->classTeacher->user);

    allMarksEditPage($this->exam, $this->subject, $this->class)->assertForbidden();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertActionHidden(TestAction::make('enterMarks')->table($this->exam->subjectConfigs()->first()))
        ->assertActionHidden(TestAction::make('uploadAllSubjectsMarks')->table());
});

it('lets a class teacher change the marks of any subject in their own class by default', function () {
    $this->actingAs($this->classTeacher->user);

    $student = StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'roll_no' => 1,
        'student_id' => 'STU-1',
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => 'active',
    ]);
    StudentResult::create(['exam_id' => $this->exam->id, 'subject_id' => $this->subject->id, 'class_id' => $this->class->id, 'student_id' => $student->id, 'written_marks' => 40]);

    allMarksEditPage($this->exam, $this->subject, $this->class)->assertOk();

    Livewire::test(SubjectConfigsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => ViewExam::class])
        ->assertActionVisible(TestAction::make('enterMarks')->table($this->exam->subjectConfigs()->first()))
        ->assertActionVisible(TestAction::make('uploadAllSubjectsMarks')->table());

    $page = Livewire::test(EnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $this->subject->id, 'classId' => $this->class->id])
        ->set("marks.{$student->id}.written_marks", 75)
        ->call('save')
        ->assertHasNoErrors();

    expect(StudentResult::sole()->written_marks)->toEqual(75);

    // A published result stays locked for the class teacher too.
    $this->exam->update(['is_published' => true]);
    $page->set("marks.{$student->id}.written_marks", 90)->call('save');

    expect(StudentResult::sole()->written_marks)->toEqual(75);
});

it('does not open other classes or subjects outside the exam to a class teacher', function () {
    $this->actingAs($this->classTeacher->user);

    $other = allMarksEditClass('Class 8');

    allMarksEditPage($other['exam'], $other['subject'], $other['class'])->assertForbidden();
    // Another class's exam passed off with their own class in the URL.
    allMarksEditPage($other['exam'], $other['subject'], $this->class)->assertForbidden();
    allMarksEditPage($this->exam, $other['subject'], $this->class)->assertForbidden();
});

it('gives nothing to a teacher who is not the class teacher', function () {
    $this->actingAs(allMarksEditTeacher()->user);

    allMarksEditPage($this->exam, $this->subject, $this->class)->assertForbidden();
});
