<?php

use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\BuildStudentMarksDetail;
use App\Actions\CalculateExamRankings;
use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\ResultComponentSource;
use App\Enums\ResultFullMarksMode;
use App\Enums\ResultRounding;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\ResultRules\Pages\CreateResultRule;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\StudentAttendanceMark;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Results out of each subject's own full marks: Drawing out of 30 and
 * General Knowledge out of 50 stay so, never turned into 100.
 */
const SUBJECT_FULL_MARKS_TEST_SESSION = 2027;

function subjectFullMarksTestSubject(Classes $class, string $name): Subject
{
    $subject = Subject::create(['name' => $name, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $subject->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    return $subject;
}

function subjectFullMarksTestExam(Classes $class, ExamType $examType, string $startDate): Exam
{
    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => SUBJECT_FULL_MARKS_TEST_SESSION,
        'start_date' => $startDate,
        'end_date' => date('Y-m-d', strtotime("{$startDate} +1 day")),
        'is_published' => false,
    ]);
}

function subjectFullMarksTestMarks(Exam $exam, Subject $subject, StudentProfile $student, float $totalMarks, float $marks): void
{
    ExamSubjectConfig::firstOrCreate(
        ['exam_id' => $exam->id, 'subject_id' => $subject->id],
        ['written_total' => $totalMarks, 'total_marks' => $totalMarks, 'pass_mark' => round($totalMarks * 0.33)],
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

function subjectFullMarksTestResult(Exam $exam, StudentProfile $student, Subject $subject): StudentResult
{
    return StudentResult::where('exam_id', $exam->id)->where('student_id', $student->id)->where('subject_id', $subject->id)->sole();
}

/**
 * @param  list<array<string, mixed>>  $components
 */
function subjectFullMarksTestRule(Classes $class, ExamType $target, array $components, ResultFullMarksMode $mode = ResultFullMarksMode::SubjectOwn): ResultRule
{
    $rule = ResultRule::factory()->create([
        'name' => 'Own full marks rule',
        'target_exam_type_id' => $target->id,
        'full_marks' => 100,
        'full_marks_mode' => $mode,
        'rounding' => ResultRounding::Decimal,
    ]);
    $rule->classes()->attach($class);

    foreach ($components as $index => $component) {
        $rule->components()->create([...$component, 'sort_order' => $index]);
    }

    return $rule;
}

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Four', 'order' => 4, 'is_active' => true]);
    $this->student = StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => 16,
        'current_class_id' => $this->class->id,
        'session_year' => SUBJECT_FULL_MARKS_TEST_SESSION,
        'gender' => 'male',
        'status' => 'active',
    ]);
    $this->examType = ExamType::create(['name' => 'Second Terminal', 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $this->examType->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);
    $this->drawing = subjectFullMarksTestSubject($this->class, 'Drawing');
    $this->knowledge = subjectFullMarksTestSubject($this->class, 'General Knowledge');
    $this->exam = subjectFullMarksTestExam($this->class, $this->examType, SUBJECT_FULL_MARKS_TEST_SESSION.'-06-01');
});

it('keeps each subject out of its own full marks', function () {
    subjectFullMarksTestRule($this->class, $this->examType, [['exam_type_id' => $this->examType->id, 'weight_percent' => 100]]);
    subjectFullMarksTestMarks($this->exam, $this->drawing, $this->student, 30, 29);
    subjectFullMarksTestMarks($this->exam, $this->knowledge, $this->student, 50, 47);

    app(CalculateExamRankings::class)->execute($this->exam);

    $drawing = subjectFullMarksTestResult($this->exam, $this->student, $this->drawing);
    $knowledge = subjectFullMarksTestResult($this->exam, $this->student, $this->knowledge);

    expect([$drawing->final_marks, $drawing->final_full_marks])->toBe([29.0, 30.0])
        ->and([$knowledge->final_marks, $knowledge->final_full_marks])->toBe([47.0, 50.0])
        ->and(StudentMeritRanking::where('student_id', $this->student->id)->value('total_marks'))->toBe(76.0);
});

it('still turns every subject into the rule\'s full marks where the rule says so', function () {
    subjectFullMarksTestRule($this->class, $this->examType, [['exam_type_id' => $this->examType->id, 'weight_percent' => 100]], ResultFullMarksMode::Fixed);
    subjectFullMarksTestMarks($this->exam, $this->drawing, $this->student, 30, 29);

    app(CalculateExamRankings::class)->execute($this->exam);

    $drawing = subjectFullMarksTestResult($this->exam, $this->student, $this->drawing);

    expect([$drawing->final_marks, $drawing->final_full_marks])->toBe([96.67, 100.0]);
});

it('shares each subject\'s own full marks among the parts', function () {
    $tutorial = ExamType::create(['name' => 'Tutorial', 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $tutorial->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);
    $tutorialExam = subjectFullMarksTestExam($this->class, $tutorial, SUBJECT_FULL_MARKS_TEST_SESSION.'-03-01');

    subjectFullMarksTestRule($this->class, $this->examType, [
        ['exam_type_id' => $tutorial->id, 'weight_percent' => 15],
        ['exam_type_id' => $this->examType->id, 'weight_percent' => 85],
    ]);
    // 80% in both: 80% of 7.5 = 6 and 80% of 42.5 = 34
    subjectFullMarksTestMarks($tutorialExam, $this->knowledge, $this->student, 15, 12);
    subjectFullMarksTestMarks($this->exam, $this->knowledge, $this->student, 50, 40);

    app(CalculateExamRankings::class)->execute($this->exam);

    $knowledge = subjectFullMarksTestResult($this->exam, $this->student, $this->knowledge);

    expect([$knowledge->final_marks, $knowledge->final_full_marks])->toBe([40.0, 50.0])
        ->and(collect($knowledge->result_breakdown)->pluck('marks')->all())->toBe([6, 34]);
});

it('scales attendance steps written for the rule\'s full marks to each subject', function () {
    subjectFullMarksTestRule($this->class, $this->examType, [
        ['exam_type_id' => $this->examType->id, 'weight_percent' => 90],
        [
            'source' => ResultComponentSource::Attendance,
            'weight_percent' => 10,
            'attendance_method' => AttendanceMarksMethod::Slab,
            'attendance_slabs' => [['min_percent' => 90, 'marks' => 10], ['min_percent' => 50, 'marks' => 6]],
            'must_pass' => true,
            'pass_marks' => 6,
        ],
    ]);
    subjectFullMarksTestMarks($this->exam, $this->knowledge, $this->student, 50, 45);

    // 9 of 10 days: the 90% step - 10 of 10 on 100 marks, 5 of 5 on 50
    foreach (range(1, 10) as $day) {
        Attendance::create([
            'attendable_type' => StudentProfile::class,
            'attendable_id' => $this->student->id,
            'class_id' => $this->class->id,
            'date' => sprintf('%d-01-%02d', SUBJECT_FULL_MARKS_TEST_SESSION, $day),
            'status' => $day <= 9 ? AttendanceStatus::Present : AttendanceStatus::Absent,
            'source' => AttendanceSource::Manual,
        ]);
    }

    app(CalculateExamRankings::class)->execute($this->exam);

    $attendancePart = collect(subjectFullMarksTestResult($this->exam, $this->student, $this->knowledge)->result_breakdown)->last();

    expect((float) $attendancePart['marks'])->toBe(5.0)
        ->and($attendancePart['passed'])->toBeTrue();
});

it('limits and shares a hand-written number by each subject\'s own full marks', function () {
    subjectFullMarksTestRule($this->class, $this->examType, [
        ['exam_type_id' => $this->examType->id, 'weight_percent' => 90],
        ['source' => ResultComponentSource::Attendance, 'weight_percent' => 10, 'attendance_input' => AttendanceMarksInput::ManualPerSubject],
    ]);
    subjectFullMarksTestMarks($this->exam, $this->knowledge, $this->student, 50, 45);
    StudentAttendanceMark::factory()->create(['exam_id' => $this->exam->id, 'student_id' => $this->student->id, 'subject_id' => $this->knowledge->id, 'marks' => 4]);

    $resolver = app(ResolveManualAttendanceMarks::class);

    expect($resolver->maxMarks($this->exam, $resolver->settingsFor($this->exam), $this->knowledge->id))->toBe(5.0);

    app(CalculateExamRankings::class)->execute($this->exam);

    $attendancePart = collect(subjectFullMarksTestResult($this->exam, $this->student, $this->knowledge)->result_breakdown)->last();

    expect((float) $attendancePart['marks'])->toBe(4.0);
});

it('saves the rule\'s choice from the form', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateResultRule::class)
        ->fillForm([
            'name' => 'Second Terminal',
            'classes' => [$this->class->id],
            'target_exam_type_id' => $this->examType->id,
            'full_marks_mode' => ResultFullMarksMode::SubjectOwn->value,
            'rounding' => ResultRounding::Decimal->value,
            'components' => [['source' => 'exam', 'exam_type_id' => $this->examType->id, 'weight_percent' => 100]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    expect(ResultRule::sole()->full_marks_mode)->toBe(ResultFullMarksMode::SubjectOwn)
        ->and(ResultRule::sole()->snapshot()['full_marks_mode'])->toBe('subject');
});

it('shows marks left as they were once on the result page, and converted ones with their arrow', function () {
    $tutorial = ExamType::create(['name' => 'Tutorial', 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $tutorial->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);
    $tutorialExam = subjectFullMarksTestExam($this->class, $tutorial, SUBJECT_FULL_MARKS_TEST_SESSION.'-03-01');

    subjectFullMarksTestRule($this->class, $this->examType, [
        ['exam_type_id' => $tutorial->id, 'weight_percent' => 15],
        ['exam_type_id' => $this->examType->id, 'weight_percent' => 85],
    ]);
    subjectFullMarksTestMarks($tutorialExam, $this->knowledge, $this->student, 15, 12);
    subjectFullMarksTestMarks($this->exam, $this->knowledge, $this->student, 50, 40);
    // Drawing has no tutorial: its own exam gives all 30 of 30, unchanged
    subjectFullMarksTestMarks($this->exam, $this->drawing, $this->student, 30, 29);

    app(CalculateExamRankings::class)->execute($this->exam);

    ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)->handle(StudentMeritRanking::where('student_id', $this->student->id)->sole());
    $html = view('filament.shared.student-marks-detail', compact('rows', 'summary'))->render();

    expect($html)->toContain('Second Terminal: 29/30')
        ->not->toContain('29/30 → 29/30')
        ->toContain('Tutorial: 12/15 → 6/7.5')
        ->toContain('Second Terminal: 40/50 → 34/42.5');
});
