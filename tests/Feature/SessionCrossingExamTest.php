<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\EnterStudentMarks as AdminEnterStudentMarks;
use App\Filament\Student\Widgets\StudentUpcomingExamWidget;
use App\Filament\Teacher\Widgets\TeacherMarksPendingWidget;
use App\Filament\Teacher\Widgets\TeacherUpcomingExamsWidget;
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
 * An SSC test of session 2026 that runs 02-12-2026 to 24-02-2027, while the
 * next batch is promoted into Class 10 (session 2027) in January.
 *
 * @return array{class: Classes, subject: Subject, exam: Exam, sscStudent: StudentProfile, nextBatchStudent: StudentProfile}
 */
function makeSessionCrossingExamScenario(): array
{
    $class = Classes::create(['name' => 'Class 10', 'order' => 10, 'is_active' => true]);

    $subject = Subject::create(['name' => 'Bangla 1st Paper', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['group_id' => null, 'subject_type' => SubjectType::Compulsory->value]);

    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'SSC Final Test'])->id,
        'class_id' => $class->id,
        'session_year' => 2026,
        'start_date' => '2026-12-02',
        'end_date' => '2027-02-24',
        'is_published' => false,
    ]);

    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'total_marks' => 100,
        'pass_mark' => 33,
    ]);

    return [
        'class' => $class,
        'subject' => $subject,
        'exam' => $exam,
        'sscStudent' => makeSessionCrossingStudent($class, 2026, 1),
        'nextBatchStudent' => makeSessionCrossingStudent($class, 2027, 2),
    ];
}

function makeSessionCrossingStudent(Classes $class, int $sessionYear, int $rollNo): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => $sessionYear,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function makeSessionCrossingTeacher(Classes $class, Subject $subject, int $sessionYear): TeacherProfile
{
    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    TeacherSubject::create([
        'teacher_id' => $teacher->id,
        'subject_id' => $subject->id,
        'class_id' => $class->id,
        'session_year' => $sessionYear,
    ]);

    return $teacher;
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 1, 15));
});

it('limits the students sitting an exam to the exam\'s own session', function () {
    ['exam' => $exam, 'sscStudent' => $sscStudent] = makeSessionCrossingExamScenario();

    expect(StudentProfile::sittingExam($exam)->pluck('id')->all())->toBe([$sscStudent->id]);
});

it('lists only the exam session\'s students on the marks entry sheet', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    ['class' => $class, 'subject' => $subject, 'exam' => $exam, 'sscStudent' => $sscStudent] = makeSessionCrossingExamScenario();

    $students = Livewire::test(AdminEnterStudentMarks::class, [
        'examId' => $exam->id,
        'subjectId' => $subject->id,
        'classId' => $class->id,
    ])->instance()->getStudents();

    expect($students->pluck('id')->all())->toBe([$sscStudent->id]);
});

it('keeps an unpublished exam of last session on the teacher\'s pending marks after the new year', function () {
    ['class' => $class, 'subject' => $subject, 'exam' => $exam] = makeSessionCrossingExamScenario();
    $teacher = makeSessionCrossingTeacher($class, $subject, 2026);

    $this->actingAs($teacher->user);

    expect(TeacherMarksPendingWidget::canView())->toBeTrue()
        ->and((new TeacherMarksPendingWidget)->getViewData()['pending'])->toHaveCount(1);

    $exam->update(['is_published' => true]);

    expect((new TeacherMarksPendingWidget)->getViewData()['pending'])->toHaveCount(0);
});

it('does not ask a teacher assigned only in the new session for last session\'s marks', function () {
    ['class' => $class, 'subject' => $subject] = makeSessionCrossingExamScenario();
    $teacher = makeSessionCrossingTeacher($class, $subject, 2027);

    $this->actingAs($teacher->user);

    expect((new TeacherMarksPendingWidget)->getViewData()['pending'])->toHaveCount(0);
});

it('shows last session\'s exam starting after the new year as upcoming to its teachers', function () {
    ['class' => $class, 'subject' => $subject, 'exam' => $exam] = makeSessionCrossingExamScenario();
    $exam->update(['start_date' => '2027-01-30']);
    $teacher = makeSessionCrossingTeacher($class, $subject, 2026);

    $this->actingAs($teacher->user);

    expect((new TeacherUpcomingExamsWidget)->getViewData()['exams'])->toHaveCount(1);
});

it('leaves an unpublished exam that ended before the current session off the dashboards', function () {
    ['exam' => $exam] = makeSessionCrossingExamScenario();
    $exam->update(['end_date' => '2026-12-20']);

    expect(Exam::inCurrentSessionOrCarriedOver()->pluck('id')->all())->toBe([]);
});

it('shows a session-crossing exam as upcoming only to its own batch', function () {
    ['exam' => $exam, 'sscStudent' => $sscStudent, 'nextBatchStudent' => $nextBatchStudent] = makeSessionCrossingExamScenario();
    $exam->update(['start_date' => '2027-01-30']);

    $this->actingAs($sscStudent->user);
    expect((new StudentUpcomingExamWidget)->getViewData()['exams'])->toHaveCount(1);

    $this->actingAs($nextBatchStudent->user);
    expect((new StudentUpcomingExamWidget)->getViewData()['exams'])->toHaveCount(0);
});
