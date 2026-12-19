<?php

use App\Actions\BuildExamResultReport;
use App\Actions\BuildExamTabulationSheetDetail;
use App\Actions\BuildStudentMarksDetail;
use App\Actions\CalculateExamRankings;
use App\Actions\CalculateWeightedResults;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceMode;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\ResultComponentSource;
use App\Enums\ResultRounding;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\StudentAttendanceSummary;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * The school's practice: Tutorial 15 + Half Yearly scaled to 75 + Attendance 10 = 100.
 */
const TUTORIAL_TEST_SESSION = 2027;

function tutorialTestClass(): Classes
{
    return Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);
}

function tutorialTestSubject(Classes $class, string $name, ?Subject $parent = null): Subject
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

function tutorialTestStudent(Classes $class): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => random_int(1, 999),
        'current_class_id' => $class->id,
        'session_year' => TUTORIAL_TEST_SESSION,
        'gender' => 'male',
        'status' => 'active',
    ]);
}

function tutorialTestExamType(string $name): ExamType
{
    $examType = ExamType::create(['name' => $name, 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $examType->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);

    return $examType;
}

function tutorialTestExam(Classes $class, ExamType $examType, string $startDate): Exam
{
    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => TUTORIAL_TEST_SESSION,
        'start_date' => $startDate,
        'end_date' => date('Y-m-d', strtotime("{$startDate} +1 day")),
        'is_published' => false,
    ]);
}

/**
 * The subject in the exam out of $totalMarks, with the student's marks (null = absent).
 */
function tutorialTestMarks(Exam $exam, Subject $subject, StudentProfile $student, float $totalMarks, ?float $marks): void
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
        'is_absent' => $marks === null,
    ]);
}

/**
 * A rule: Tutorial 15% + Half Yearly 75% + Attendance 10%, out of 100.
 *
 * @param  array<string, mixed>  $attendance  attendance part settings
 * @param  array<string, mixed>  $ruleAttributes
 */
function tutorialTestRule(Classes $class, ExamType $tutorial, ExamType $halfYearly, array $attendance = [], array $ruleAttributes = []): ResultRule
{
    $rule = ResultRule::factory()->create(['name' => 'Half Yearly rule', 'target_exam_type_id' => $halfYearly->id, 'full_marks' => 100, ...$ruleAttributes]);
    $rule->classes()->attach($class);

    $rule->components()->create(['exam_type_id' => $tutorial->id, 'weight_percent' => 15, 'sort_order' => 0]);
    $rule->components()->create(['exam_type_id' => $halfYearly->id, 'weight_percent' => 75, 'sort_order' => 1]);
    $rule->components()->create([
        'source' => ResultComponentSource::Attendance,
        'weight_percent' => 10,
        'attendance_method' => AttendanceMarksMethod::Proportional,
        'sort_order' => 2,
        ...$attendance,
    ]);

    return $rule;
}

/**
 * One attendance row per status, on consecutive January days.
 *
 * @param  list<AttendanceStatus>  $statuses
 */
function tutorialTestAttendance(StudentProfile $student, Classes $class, array $statuses, ?Subject $subject = null, int $firstDay = 1): void
{
    foreach (array_values($statuses) as $index => $status) {
        Attendance::create([
            'attendable_type' => StudentProfile::class,
            'attendable_id' => $student->id,
            'class_id' => $class->id,
            'subject_id' => $subject?->id,
            'date' => sprintf('%d-01-%02d', TUTORIAL_TEST_SESSION, $firstDay + $index),
            'status' => $status,
            'source' => AttendanceSource::Manual,
        ]);
    }
}

function tutorialTestResult(Exam $exam, StudentProfile $student, Subject $subject): StudentResult
{
    return StudentResult::where('exam_id', $exam->id)->where('student_id', $student->id)->where('subject_id', $subject->id)->sole();
}

/**
 * @return list<AttendanceStatus> $present days present out of $total
 */
function tutorialTestDays(int $present, int $total): array
{
    return [
        ...array_fill(0, $present, AttendanceStatus::Present),
        ...array_fill(0, $total - $present, AttendanceStatus::Absent),
    ];
}

beforeEach(function () {
    $this->class = tutorialTestClass();
    $this->student = tutorialTestStudent($this->class);
    $this->tutorial = tutorialTestExamType('Tutorial');
    $this->halfYearly = tutorialTestExamType('Half Yearly');
    $this->bangla = tutorialTestSubject($this->class, 'Bangla');
    $this->physics = tutorialTestSubject($this->class, 'Physics');

    $this->tutorialExam = tutorialTestExam($this->class, $this->tutorial, TUTORIAL_TEST_SESSION.'-02-10');
    $this->halfYearlyExam = tutorialTestExam($this->class, $this->halfYearly, TUTORIAL_TEST_SESSION.'-06-01');
});

it('scales a 100-mark and a 75-mark half yearly to 75, then adds tutorial 15 and attendance 10', function () {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 12);
    tutorialTestMarks($this->tutorialExam, $this->physics, $this->student, 15, 12);
    // Bangla has no practical: out of 100. Physics has: its theory out of 75.
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 80);
    tutorialTestMarks($this->halfYearlyExam, $this->physics, $this->student, 75, 60);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(9, 10));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    foreach ([$this->bangla, $this->physics] as $subject) {
        $result = tutorialTestResult($this->halfYearlyExam, $this->student, $subject);

        // 12/15 → 12, 80/100 or 60/75 → 60, 9 of 10 days → 9
        expect($result->final_marks)->toBe(81.0)
            ->and(collect($result->result_breakdown)->pluck('marks')->all())->toBe([12, 60, 9])
            ->and(collect($result->result_breakdown)->pluck('name')->all())->toBe(['Tutorial', 'Half Yearly', 'Attendance']);
    }

    $attendancePart = collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->last();

    expect($attendancePart['working_days'])->toBe(10)
        ->and($attendancePart['present_days'])->toBe(9);
});

it('gives attendance marks by the highest step reached', function (int $presentDays, float $expectedMarks) {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly, [
        'attendance_method' => AttendanceMarksMethod::Slab,
        'attendance_slabs' => [['min_percent' => 90, 'marks' => 10], ['min_percent' => 80, 'marks' => 8], ['min_percent' => 70, 'marks' => 6]],
    ]);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays($presentDays, 20));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    $part = collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->last();

    expect((float) $part['marks'])->toBe($expectedMarks);
})->with([
    '95% present' => [19, 10.0],
    '85% present' => [17, 8.0],
    '70% present' => [14, 6.0],
    '60% present' => [12, 0.0],
]);

it('counts Late and Leave as present only where the rule ticks them', function (bool $countLate, bool $countLeave, float $expectedMarks) {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly, [
        'count_late_as_present' => $countLate,
        'count_leave_as_present' => $countLeave,
    ]);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    // 10 working days: 6 present, 2 late, 2 on leave
    tutorialTestAttendance($this->student, $this->class, [
        ...array_fill(0, 6, AttendanceStatus::Present),
        AttendanceStatus::Late, AttendanceStatus::Late,
        AttendanceStatus::Leave, AttendanceStatus::Leave,
    ]);

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    $part = collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->firstWhere('source', 'attendance');

    expect((float) $part['marks'])->toBe($expectedMarks);
})->with([
    'late yes, leave no' => [true, false, 8.0],
    'late no, leave no' => [false, false, 6.0],
    'late yes, leave yes' => [true, true, 10.0],
]);

it('counts a working day without a row for the student as absent', function () {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);
    $classmate = tutorialTestStudent($this->class);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    // The classmate's 10 days are the class's working days; the student has only 5 rows.
    tutorialTestAttendance($classmate, $this->class, tutorialTestDays(10, 10));
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(5, 5));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    $part = collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->last();

    expect($part['working_days'])->toBe(10)
        ->and((float) $part['marks'])->toBe(5.0);
});

it('uses the total written on the Attendance Totals page before the daily attendance', function () {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(2, 10));
    StudentAttendanceSummary::create([
        'exam_id' => $this->halfYearlyExam->id,
        'student_id' => $this->student->id,
        'class_id' => $this->class->id,
        'working_days' => 100,
        'present_days' => 70,
    ]);

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    $part = collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->last();

    expect($part['working_days'])->toBe(100)
        ->and($part['present_days'])->toBe(70)
        ->and((float) $part['marks'])->toBe(7.0);
});

it('counts only the attendance between the exam\'s two attendance dates', function () {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);
    $this->halfYearlyExam->update(['attendance_from' => TUTORIAL_TEST_SESSION.'-01-06', 'attendance_to' => TUTORIAL_TEST_SESSION.'-01-10']);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    // Jan 1-5 absent (outside), Jan 6-10 present.
    tutorialTestAttendance($this->student, $this->class, [
        ...array_fill(0, 5, AttendanceStatus::Absent),
        ...array_fill(0, 5, AttendanceStatus::Present),
    ]);

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    $part = collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->last();

    expect($part['working_days'])->toBe(5)
        ->and((float) $part['marks'])->toBe(10.0);
});

it('counts each subject\'s own attendance under class-wise attendance', function () {
    AttendanceSetting::current()->update(['attendance_mode' => AttendanceMode::ClassWise]);
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    tutorialTestMarks($this->halfYearlyExam, $this->physics, $this->student, 75, 75);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(10, 10), $this->bangla);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(5, 10), $this->physics);

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    // No tutorial held: attendance's share grows, so compare the percentage scored in it.
    expect((float) collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->result_breakdown)->last()['percentage'])->toBe(100.0)
        ->and((float) collect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->physics)->result_breakdown)->last()['percentage'])->toBe(50.0);
});

it('fails every subject when attendance must be passed and is not', function () {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly, ['must_pass' => true, 'pass_marks' => 5]);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(4, 10));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    $result = tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla);

    // 15 + 75 + 4 = 94, yet attendance 4 is below its pass marks 5.
    expect($result->final_marks)->toBe(94.0)
        ->and($result->failsARequiredComponent())->toBeTrue();
});

it('leaves out a tutorial held after the half yearly, unless the admin ticks it on the exam', function () {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);
    $laterTutorial = tutorialTestExam($this->class, $this->tutorial, TUTORIAL_TEST_SESSION.'-09-10');

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($laterTutorial, $this->bangla, $this->student, 15, 0);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(10, 10));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    expect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->final_marks)->toBe(100.0);

    // Only the later tutorial ticked: 0 of 15.
    $this->halfYearlyExam->update(['result_source_exam_ids' => [$laterTutorial->id]]);
    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    expect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->final_marks)->toBe(85.0);
});

it('averages the best tutorials as the rule part says, whatever the exam type says', function () {
    $rule = tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);
    $rule->components()->where('exam_type_id', $this->tutorial->id)->update(['count_method' => CountMethod::BestN, 'best_n_count' => 1]);
    $secondTutorial = tutorialTestExam($this->class, $this->tutorial, TUTORIAL_TEST_SESSION.'-03-10');

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 15);
    tutorialTestMarks($secondTutorial, $this->bangla, $this->student, 15, 0);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 100);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(10, 10));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    // Best 1 of (15, 0) instead of the exam type's average.
    expect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->final_marks)->toBe(100.0);
});

it('adds a tutorial held on the main subject to each of its papers in the test', function () {
    $test = tutorialTestExamType('Test');
    $rule = ResultRule::factory()->create(['target_exam_type_id' => $test->id, 'full_marks' => 100]);
    $rule->classes()->attach($this->class);
    $rule->components()->create(['exam_type_id' => $this->tutorial->id, 'weight_percent' => 25, 'sort_order' => 0]);
    $rule->components()->create(['exam_type_id' => $test->id, 'weight_percent' => 75, 'sort_order' => 1]);

    $firstPaper = tutorialTestSubject($this->class, 'Physics 1st Paper', $this->physics);
    $secondPaper = tutorialTestSubject($this->class, 'Physics 2nd Paper', $this->physics);
    $testExam = tutorialTestExam($this->class, $test, TUTORIAL_TEST_SESSION.'-11-01');

    tutorialTestMarks($this->tutorialExam, $this->physics, $this->student, 25, 20);
    tutorialTestMarks($testExam, $firstPaper, $this->student, 75, 75);
    tutorialTestMarks($testExam, $secondPaper, $this->student, 75, 30);

    app(CalculateWeightedResults::class)->execute($testExam);

    // Tutorial 20/25 → 20 in each paper; 75/75 → 75 and 30/75 → 30.
    expect(tutorialTestResult($testExam, $this->student, $firstPaper)->final_marks)->toBe(95.0)
        ->and(tutorialTestResult($testExam, $this->student, $secondPaper)->final_marks)->toBe(50.0);
});

it('adds the two papers of a tutorial together for an exam held on the main subject', function () {
    $firstPaper = tutorialTestSubject($this->class, 'Physics 1st Paper', $this->physics);
    $secondPaper = tutorialTestSubject($this->class, 'Physics 2nd Paper', $this->physics);
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);

    tutorialTestMarks($this->tutorialExam, $firstPaper, $this->student, 15, 15);
    tutorialTestMarks($this->tutorialExam, $secondPaper, $this->student, 15, 9);
    tutorialTestMarks($this->halfYearlyExam, $this->physics, $this->student, 75, 75);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(10, 10));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    // (15 + 9) / 30 = 80% of 15 = 12
    expect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->physics)->final_marks)->toBe(97.0);
});

it('rounds each part first where the rule says so', function (bool $roundEachComponent, float $expected) {
    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly, [], [
        'rounding' => ResultRounding::Up,
        'round_each_component' => $roundEachComponent,
    ]);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 10.4);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 67);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(10, 10));

    app(CalculateWeightedResults::class)->execute($this->halfYearlyExam);

    // Tutorial 10.4, Half Yearly 67 × 0.75 = 50.25, Attendance 10
    expect(tutorialTestResult($this->halfYearlyExam, $this->student, $this->bangla)->final_marks)->toBe($expected);
})->with([
    'final only: 70.65 → 71' => [false, 71.0],
    'each part: 11 + 51 + 10' => [true, 72.0],
]);

it('shows the parts on each paper only where the rule says so', function () {
    $rule = tutorialTestRule($this->class, $this->tutorial, $this->halfYearly, ['must_pass' => true, 'pass_marks' => 5], [
        'show_on_marksheet' => false,
        'show_on_tabulation_sheet' => true,
        'show_on_result_report' => true,
    ]);

    tutorialTestMarks($this->tutorialExam, $this->bangla, $this->student, 15, 12);
    tutorialTestMarks($this->halfYearlyExam, $this->bangla, $this->student, 100, 80);
    tutorialTestAttendance($this->student, $this->class, tutorialTestDays(4, 10));

    app(CalculateExamRankings::class)->execute($this->halfYearlyExam);

    $ranking = StudentMeritRanking::where('exam_id', $this->halfYearlyExam->id)->sole();
    $marksRow = app(BuildStudentMarksDetail::class)->handle($ranking)['rows']->first();

    // Hidden parts leave only the exam's own part - its total and what it converted to.
    expect($marksRow['components'])->toHaveCount(1)
        ->and($marksRow['components'][0])->toMatchArray(['name' => 'Half Yearly', 'is_own' => true, 'raw_marks' => 80.0, 'raw_total' => 100.0, 'marks' => 60.0, 'out_of' => 75.0]);

    $tabulation = app(BuildExamTabulationSheetDetail::class)->handle($this->halfYearlyExam->refresh());

    expect($tabulation['rows']->first()['marks'][$this->bangla->id]['parts'])->toBe(['T 12', 'A 4'])
        // This exam's own marks are in its C column, not a part under it.
        ->and($tabulation['rows']->first()['marks'][$this->bangla->id]['mark_parts']['written'])->toBe(80.0)
        ->and($tabulation['partLegend'])->toBe('C = CQ, T = Tutorial, A = Attendance');

    $report = app(BuildExamResultReport::class)->handle($this->halfYearlyExam);

    expect($report['partRows'])->toHaveCount(1)
        ->and($report['partRows'][0]['label'])->toBe('Failed in Attendance')
        ->and($report['partRows'][0]['total'])->toBe(1);

    // Switched round: the marksheet shows the parts, the other papers do not.
    $rule->update(['show_on_marksheet' => true, 'show_on_tabulation_sheet' => false, 'show_on_result_report' => false]);

    expect(collect(app(BuildStudentMarksDetail::class)->handle($ranking)['rows']->first()['components'])->pluck('name')->all())->toBe(['Tutorial', 'Half Yearly', 'Attendance'])
        ->and(app(BuildExamTabulationSheetDetail::class)->handle($this->halfYearlyExam)['rows']->first()['marks'][$this->bangla->id]['parts'])->toBe([])
        ->and(app(BuildExamResultReport::class)->handle($this->halfYearlyExam)['partRows'])->toBe([]);
});

it('lets the admin choose the counted exams and attendance dates on the exam, starting from the defaults', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    tutorialTestRule($this->class, $this->tutorial, $this->halfYearly);
    $laterTutorial = tutorialTestExam($this->class, $this->tutorial, TUTORIAL_TEST_SESSION.'-09-10');

    Livewire::test(EditExam::class, ['record' => $this->halfYearlyExam->getRouteKey()])
        ->assertSchemaStateSet([
            'result_source_exam_ids' => [(string) $this->tutorialExam->id],
            'attendance_from' => TUTORIAL_TEST_SESSION.'-01-01',
            'attendance_to' => TUTORIAL_TEST_SESSION.'-05-31',
        ])
        ->fillForm([
            'result_source_exam_ids' => [$this->tutorialExam->id, $laterTutorial->id],
            'attendance_from' => TUTORIAL_TEST_SESSION.'-02-01',
            'attendance_to' => TUTORIAL_TEST_SESSION.'-05-15',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $exam = $this->halfYearlyExam->refresh();

    expect($exam->result_source_exam_ids)->toBe([$this->tutorialExam->id, $laterTutorial->id])
        ->and($exam->attendance_from->toDateString())->toBe(TUTORIAL_TEST_SESSION.'-02-01')
        ->and($exam->attendance_to->toDateString())->toBe(TUTORIAL_TEST_SESSION.'-05-15');
});

it('hides the result rule settings on an exam no rule makes', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Livewire::test(EditExam::class, ['record' => $this->halfYearlyExam->getRouteKey()])
        ->assertFormFieldHidden('result_source_exam_ids')
        ->assertFormFieldHidden('attendance_from');
});
