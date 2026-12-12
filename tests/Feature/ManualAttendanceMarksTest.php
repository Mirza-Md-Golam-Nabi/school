<?php

use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\Attendance\SaveStudentAttendanceMarksAction;
use App\Actions\CalculateWeightedResults;
use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceStatus;
use App\Enums\CountMethod;
use App\Enums\EmploymentStatus;
use App\Enums\ExamConfigType;
use App\Enums\Gender;
use App\Enums\ResultComponentSource;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Pages\EnterStudentMarks;
use App\Filament\Pages\ExamAttendanceTotals;
use App\Filament\Resources\Exams\Actions\ExamResultActions;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Teacher\Pages\EnterStudentMarks as TeacherEnterStudentMarks;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\StudentAttendanceMark;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Half Yearly 90% + Attendance 10% (marks written by hand), out of 100.
 */
function manualAttendanceRule(Classes $class, ExamType $halfYearly, AttendanceMarksInput $input, array $attendance = []): ResultRule
{
    $rule = ResultRule::factory()->create(['name' => 'Half Yearly rule', 'target_exam_type_id' => $halfYearly->id, 'full_marks' => 100]);
    $rule->classes()->attach($class);

    $rule->components()->create(['exam_type_id' => $halfYearly->id, 'weight_percent' => 90, 'sort_order' => 0]);
    $rule->components()->create([
        'source' => ResultComponentSource::Attendance,
        'weight_percent' => 10,
        'attendance_method' => AttendanceMarksMethod::Proportional,
        'attendance_input' => $input,
        'sort_order' => 1,
        ...$attendance,
    ]);

    return $rule;
}

function manualAttendanceSubject(Classes $class, string $name, ?Subject $parent = null): Subject
{
    $subject = Subject::create([
        'name' => $name,
        'has_mcq' => false,
        'has_written' => true,
        'has_practical' => false,
        'is_active' => true,
        'parent_subject_id' => $parent?->id,
    ]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function manualAttendanceStudent(Classes $class, int $rollNo = 1): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => 'active',
    ]);
}

/**
 * The subject in the exam out of 100, with the student's written marks.
 */
function manualAttendanceMarks(Exam $exam, Subject $subject, StudentProfile $student, float $marks): void
{
    ExamSubjectConfig::firstOrCreate(
        ['exam_id' => $exam->id, 'subject_id' => $subject->id],
        ['written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33],
    );

    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        'written_marks' => $marks,
        'is_absent' => false,
    ]);
}

function manualAttendancePart(Exam $exam, StudentProfile $student, Subject $subject): array
{
    $result = StudentResult::where('exam_id', $exam->id)->where('student_id', $student->id)->where('subject_id', $subject->id)->sole();

    return collect($result->result_breakdown)->firstWhere('source', 'attendance');
}

function manualAttendanceWrite(Exam $exam, StudentProfile $student, ?Subject $subject, float $marks): void
{
    StudentAttendanceMark::factory()->create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'subject_id' => $subject?->id,
        'marks' => $marks,
    ]);
}

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
    $this->student = manualAttendanceStudent($this->class);
    $this->halfYearly = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $this->halfYearly->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);
    $this->bangla = manualAttendanceSubject($this->class, 'Bangla');
    $this->physics = manualAttendanceSubject($this->class, 'Physics');

    $this->exam = Exam::create([
        'exam_type_id' => $this->halfYearly->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => false,
    ]);
});

it('adds one hand-written number to every subject, ignoring the days present', function () {
    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualForAll);

    manualAttendanceMarks($this->exam, $this->bangla, $this->student, 80);
    manualAttendanceMarks($this->exam, $this->physics, $this->student, 60);
    manualAttendanceWrite($this->exam, $this->student, null, 8);
    // Daily attendance would give 0 - it is not used.
    Attendance::create([
        'attendable_type' => StudentProfile::class, 'attendable_id' => $this->student->id, 'class_id' => $this->class->id,
        'date' => now()->subDays(3)->toDateString(), 'status' => AttendanceStatus::Absent, 'source' => 'manual',
    ]);

    app(CalculateWeightedResults::class)->execute($this->exam);

    foreach ([$this->bangla, $this->physics] as $subject) {
        $part = manualAttendancePart($this->exam, $this->student, $subject);

        expect((float) $part['marks'])->toBe(8.0)
            ->and($part['is_missing'])->toBeFalse()
            ->and($part)->not->toHaveKey('working_days');
    }

    // 80% of 90 = 72, + 8
    expect(StudentResult::where('subject_id', $this->bangla->id)->value('final_marks'))->toEqual(80.0);
});

it('takes each subject\'s own hand-written number', function () {
    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualPerSubject);

    manualAttendanceMarks($this->exam, $this->bangla, $this->student, 100);
    manualAttendanceMarks($this->exam, $this->physics, $this->student, 100);
    manualAttendanceWrite($this->exam, $this->student, $this->bangla, 7);
    manualAttendanceWrite($this->exam, $this->student, $this->physics, 9.5);
    // A number for every subject is not used per subject.
    manualAttendanceWrite($this->exam, $this->student, null, 1);

    app(CalculateWeightedResults::class)->execute($this->exam);

    expect((float) manualAttendancePart($this->exam, $this->student, $this->bangla)['marks'])->toBe(7.0)
        ->and((float) manualAttendancePart($this->exam, $this->student, $this->physics)['marks'])->toBe(9.5);
});

it('shares a main subject\'s number equally among its papers, and allows the papers\' marks together', function () {
    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualPerSubject);
    $firstPaper = manualAttendanceSubject($this->class, 'Bangla 1st Paper', $this->bangla);
    $secondPaper = manualAttendanceSubject($this->class, 'Bangla 2nd Paper', $this->bangla);

    manualAttendanceMarks($this->exam, $firstPaper, $this->student, 100);
    manualAttendanceMarks($this->exam, $secondPaper, $this->student, 100);
    manualAttendanceWrite($this->exam, $this->student, $this->bangla, 17);

    app(CalculateWeightedResults::class)->execute($this->exam);

    $resolver = app(ResolveManualAttendanceMarks::class);

    expect((float) manualAttendancePart($this->exam, $this->student, $firstPaper)['marks'])->toBe(8.5)
        ->and((float) manualAttendancePart($this->exam, $this->student, $secondPaper)['marks'])->toBe(8.5)
        ->and($resolver->storageSubjectId($firstPaper->id))->toBe($this->bangla->id)
        ->and($resolver->maxMarks($this->exam, $resolver->settingsFor($this->exam), $this->bangla->id))->toBe(20.0)
        ->and($resolver->maxMarks($this->exam, $resolver->settingsFor($this->exam), $this->physics->id))->toBe(10.0);
});

it('counts a number not given as 0, flags it and lists it before calculating', function () {
    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualPerSubject, ['must_pass' => true, 'pass_marks' => 4]);
    $classmate = manualAttendanceStudent($this->class, 2);

    manualAttendanceMarks($this->exam, $this->bangla, $this->student, 100);
    manualAttendanceMarks($this->exam, $this->physics, $this->student, 100);
    manualAttendanceMarks($this->exam, $this->bangla, $classmate, 100);
    manualAttendanceWrite($this->exam, $this->student, $this->bangla, 9);
    // An entered 0 is given, not missing.
    manualAttendanceWrite($this->exam, $classmate, $this->bangla, 0);

    expect(app(ResolveManualAttendanceMarks::class)->missing($this->exam))->toBe(['count' => 1, 'subjects' => ['Physics' => 1]])
        ->and(ExamResultActions::missingAttendanceMarksWarning($this->exam))->toContain('Physics: 1');

    app(CalculateWeightedResults::class)->execute($this->exam);

    $physicsPart = manualAttendancePart($this->exam, $this->student, $this->physics);

    expect((float) $physicsPart['marks'])->toBe(0.0)
        ->and($physicsPart['is_missing'])->toBeTrue()
        ->and($physicsPart['passed'])->toBeFalse()
        ->and(manualAttendancePart($this->exam, $classmate, $this->bangla)['is_missing'])->toBeFalse();
});

it('says nothing about missing numbers when attendance is worked out from the days present', function () {
    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::Calculated);
    manualAttendanceMarks($this->exam, $this->bangla, $this->student, 100);

    expect(app(ResolveManualAttendanceMarks::class)->settingsFor($this->exam))->toBeNull()
        ->and(ExamResultActions::missingAttendanceMarksWarning($this->exam))->toBe('');
});

it('keeps the hand-written setting of a published exam\'s rule copy', function () {
    $rule = manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualForAll);
    manualAttendanceMarks($this->exam, $this->bangla, $this->student, 100);
    manualAttendanceWrite($this->exam, $this->student, null, 6);

    app(CalculateWeightedResults::class)->execute($this->exam);
    $this->exam->update(['is_published' => true]);

    $rule->components()->where('source', 'attendance')->update(['attendance_input' => AttendanceMarksInput::Calculated->value]);
    app(CalculateWeightedResults::class)->execute($this->exam->refresh());

    expect((float) manualAttendancePart($this->exam, $this->student, $this->bangla)['marks'])->toBe(6.0)
        ->and(app(ResolveManualAttendanceMarks::class)->settingsFor($this->exam)['input'])->toBe(AttendanceMarksInput::ManualForAll);
});

it('saves numbers, removes blank ones and refuses one above the limit', function () {
    $classmate = manualAttendanceStudent($this->class, 2);
    $action = app(SaveStudentAttendanceMarksAction::class);

    expect($action->handle($this->exam, $this->bangla->id, [$this->student->id => '8.5', $classmate->id => 0], 10, null))->toBe(2);
    expect(StudentAttendanceMark::where('subject_id', $this->bangla->id)->pluck('marks', 'student_id')->all())
        ->toBe([$this->student->id => 8.5, $classmate->id => 0.0]);

    $action->handle($this->exam, $this->bangla->id, [$this->student->id => 9, $classmate->id => ''], 10, null);
    expect(StudentAttendanceMark::where('subject_id', $this->bangla->id)->pluck('marks', 'student_id')->all())
        ->toBe([$this->student->id => 9.0]);

    expect(fn () => $action->handle($this->exam, $this->bangla->id, [$this->student->id => 11], 10, null))
        ->toThrow(ValidationException::class);
});

it('shows the attendance column on the admin Enter Marks page and saves a paper\'s number on its main subject', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualPerSubject);
    $firstPaper = manualAttendanceSubject($this->class, 'Bangla 1st Paper', $this->bangla);
    $secondPaper = manualAttendanceSubject($this->class, 'Bangla 2nd Paper', $this->bangla);
    foreach ([$firstPaper, $secondPaper] as $paper) {
        ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $paper->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    }

    $page = Livewire::test(EnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $firstPaper->id, 'classId' => $this->class->id])
        ->assertSee('/ 20')
        ->set("marks.{$this->student->id}.written_marks", 70)
        ->set("attendanceMarks.{$this->student->id}", 21)
        ->call('save')
        ->assertHasErrors(["attendanceMarks.{$this->student->id}"]);

    // Nothing is saved when the attendance number is wrong.
    expect(StudentResult::count())->toBe(0);

    $page->set("attendanceMarks.{$this->student->id}", 18)
        ->call('save')
        ->assertHasNoErrors();

    expect(StudentAttendanceMark::sole()->only(['subject_id', 'marks']))->toBe(['subject_id' => $this->bangla->id, 'marks' => 18.0]);

    // The other paper's page shows the same number.
    Livewire::test(EnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $secondPaper->id, 'classId' => $this->class->id])
        ->assertSet("attendanceMarks.{$this->student->id}", 18);
});

it('has no attendance column on the Enter Marks page when the rule does not ask for one per subject', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualForAll);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->bangla->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);

    Livewire::test(EnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $this->bangla->id, 'classId' => $this->class->id])
        ->set("marks.{$this->student->id}.written_marks", 70)
        ->set("attendanceMarks.{$this->student->id}", 5)
        ->call('save')
        ->assertHasNoErrors();

    expect(StudentAttendanceMark::count())->toBe(0);
});

it('lets the subject teacher write the attendance numbers', function () {
    Filament::setCurrentPanel('teacher');

    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);
    TeacherSubject::create(['teacher_id' => $teacher->id, 'class_id' => $this->class->id, 'subject_id' => $this->physics->id, 'session_year' => $this->exam->session_year]);
    $this->actingAs($teacher->user);

    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualPerSubject);
    ExamSubjectConfig::create(['exam_id' => $this->exam->id, 'subject_id' => $this->physics->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);

    Livewire::test(TeacherEnterStudentMarks::class, ['examId' => $this->exam->id, 'subjectId' => $this->physics->id, 'classId' => $this->class->id])
        ->set("attendanceMarks.{$this->student->id}", 6)
        ->call('save')
        ->assertHasNoErrors();

    expect(StudentAttendanceMark::sole()->only(['subject_id', 'marks', 'entered_by']))
        ->toBe(['subject_id' => $this->physics->id, 'marks' => 6.0, 'entered_by' => $teacher->user_id]);
});

it('takes the one number for every subject on the Attendance Totals page, saved on its own', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualForAll);

    Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->assertSee(__('Save Attendance Marks'))
        ->set("attendanceMarks.{$this->student->id}", 11)
        ->call('saveAttendanceMarks')
        ->assertHasErrors(["attendanceMarks.{$this->student->id}"])
        ->set("attendanceMarks.{$this->student->id}", 9)
        ->call('saveAttendanceMarks')
        ->assertHasNoErrors()
        ->assertNotified();

    expect(StudentAttendanceMark::sole()->only(['subject_id', 'marks']))->toBe(['subject_id' => null, 'marks' => 9.0]);
});

it('has no attendance marks box on the Attendance Totals page when the rule works attendance out', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::Calculated);

    Livewire::test(ExamAttendanceTotals::class, ['examId' => $this->exam->id])
        ->assertDontSee(__('Save Attendance Marks'))
        ->call('saveAttendanceMarks')
        ->assertNotFound();
});

it('hides the attendance dates on the exam when attendance marks are written by hand', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    manualAttendanceRule($this->class, $this->halfYearly, AttendanceMarksInput::ManualPerSubject);

    Livewire::test(EditExam::class, ['record' => $this->exam->getRouteKey()])
        ->assertFormFieldHidden('attendance_from')
        ->assertFormFieldHidden('attendance_to');
});
