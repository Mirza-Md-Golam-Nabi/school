<?php

use App\Actions\CalculateExamRankings;
use App\Enums\Gender;
use App\Enums\MergedAbsentRule;
use App\Enums\MergedComponentPassRule;
use App\Enums\MergedPassRule;
use App\Enums\ResultRounding;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectMerge;
use App\Models\ExamType;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * English 1st + 2nd paper merged, built by a result rule:
 * Annual 80% (must pass) + Tutorial 20%.
 */
beforeEach(function () {
    $this->class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true]);

    $makeSubject = function (string $name, int $sortOrder): Subject {
        $subject = Subject::create(['name' => $name, 'has_mcq' => true, 'has_written' => true, 'is_active' => true, 'sort_order' => $sortOrder]);
        $subject->classes()->attach($this->class->id, ['subject_type' => SubjectType::Compulsory->value]);

        return $subject;
    };

    $this->englishFirst = $makeSubject('English 1st Paper', 1);
    $this->englishSecond = $makeSubject('English 2nd Paper', 2);

    $annualType = ExamType::create(['name' => 'Annual', 'is_active' => true]);
    $tutorialType = ExamType::create(['name' => 'Tutorial', 'is_active' => true]);

    $makeExam = fn (ExamType $examType, string $startDate): Exam => Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $this->class->id,
        'session_year' => now()->year,
        'start_date' => $startDate,
        'end_date' => $startDate,
        'is_published' => false,
    ]);

    $this->tutorial = $makeExam($tutorialType, now()->subMonth()->toDateString());
    $this->annual = $makeExam($annualType, now()->toDateString());

    makeResultRule($this->class, $annualType, [[$annualType, 80, true], [$tutorialType, 20]]);

    $this->annual->subjectMerges()->create([
        'name' => 'English',
        'first_subject_id' => $this->englishFirst->id,
        'second_subject_id' => $this->englishSecond->id,
        'pass_rule' => MergedPassRule::Combined,
        'component_pass_rule' => MergedComponentPassRule::Combined,
        'absent_rule' => MergedAbsentRule::CountAsZero,
        'rounding' => ResultRounding::Nearest,
    ]);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function combinedMustPassConfig(Exam $exam, Subject $subject, int $totalMarks, int $passMark, array $attributes = []): void
{
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => $totalMarks,
        'total_marks' => $totalMarks,
        'pass_mark' => $passMark,
        ...$attributes,
    ]);
}

function combinedMustPassStudent(Classes $class): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Female,
        'status' => StudentStatus::Active,
    ]);
}

function combinedMustPassMarks(Exam $exam, Subject $subject, StudentProfile $student, float $written, ?float $mcq = null): void
{
    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        'written_marks' => $written,
        'mcq_marks' => $mcq,
        'is_absent' => false,
    ]);
}

/**
 * Both papers out of 100 (pass 33) in the Annual and out of 20 in the
 * Tutorial; the student's Annual and Tutorial marks per paper.
 *
 * @param  array{0: float, 1: float}  $annualMarks
 * @param  array{0: float, 1: float}  $tutorialMarks
 */
function combinedMustPassRankingFor(object $test, array $annualMarks, array $tutorialMarks): StudentMeritRanking
{
    $student = combinedMustPassStudent($test->class);

    foreach ([$test->englishFirst, $test->englishSecond] as $index => $paper) {
        combinedMustPassConfig($test->annual, $paper, 100, 33);
        combinedMustPassConfig($test->tutorial, $paper, 20, 7);
        combinedMustPassMarks($test->annual, $paper, $student, $annualMarks[$index]);
        combinedMustPassMarks($test->tutorial, $paper, $student, $tutorialMarks[$index]);
    }

    app(CalculateExamRankings::class)->execute($test->annual);

    return StudentMeritRanking::where('student_id', $student->id)->sole();
}

it('passes the must-pass Annual on both papers\' marks together', function () {
    // Annual (54 + 16) ÷ 200 = 35% - passes 33% though the 2nd paper alone does not.
    $ranking = combinedMustPassRankingFor($this, [54, 16], [13, 12]);

    expect((float) $ranking->gpa)->toBeGreaterThan(0.0);
});

it('still fails when the papers\' Annual marks together miss the pass mark', function () {
    // Annual (40 + 20) ÷ 200 = 30% fails, though full Tutorial marks lift the final marks to 44%.
    $ranking = combinedMustPassRankingFor($this, [40, 20], [20, 20]);

    expect((float) $ranking->gpa)->toBe(0.0);
});

it('needs the must-pass Annual passed in each paper under the each-paper rule', function () {
    ExamSubjectMerge::query()->update(['pass_rule' => MergedPassRule::EachPaper]);

    $ranking = combinedMustPassRankingFor($this, [54, 16], [13, 12]);

    expect((float) $ranking->gpa)->toBe(0.0);
});

it('adds the papers\' Annual marks by their full marks when those differ', function () {
    $student = combinedMustPassStudent($this->class);

    // 1st paper out of 100 (pass 33), 2nd out of 50 (pass 17).
    // (45 + 8) ÷ 150 = 35.3% ≥ (33 + 17) ÷ 150 = 33.3% - an average of the
    // two percentages, (45% + 16%) ÷ 2 = 30.5%, would fail.
    combinedMustPassConfig($this->annual, $this->englishFirst, 100, 33);
    combinedMustPassConfig($this->annual, $this->englishSecond, 50, 17);
    combinedMustPassMarks($this->annual, $this->englishFirst, $student, 45);
    combinedMustPassMarks($this->annual, $this->englishSecond, $student, 8);

    foreach ([$this->englishFirst, $this->englishSecond] as $paper) {
        combinedMustPassConfig($this->tutorial, $paper, 20, 7);
        combinedMustPassMarks($this->tutorial, $paper, $student, 20);
    }

    app(CalculateExamRankings::class)->execute($this->annual);

    expect((float) StudentMeritRanking::where('student_id', $student->id)->sole()->gpa)->toBeGreaterThan(0.0);
});

it('checks the Annual MCQ pass marks added up or per paper by the merge\'s MCQ / CQ rule', function (MergedComponentPassRule $componentPassRule, bool $passes) {
    ExamSubjectMerge::query()->update(['component_pass_rule' => $componentPassRule]);
    $student = combinedMustPassStudent($this->class);
    $mcqPass = ['mcq_total' => 30, 'mcq_pass_mark' => 10, 'written_total' => 70, 'check_mcq_pass' => true];

    // MCQ 12 + 9 = 21 ≥ 10 + 10, but the 2nd paper's 9 alone misses its 10.
    foreach ([[$this->englishFirst, 12], [$this->englishSecond, 9]] as [$paper, $mcq]) {
        combinedMustPassConfig($this->annual, $paper, 100, 33, $mcqPass);
        combinedMustPassMarks($this->annual, $paper, $student, 50, $mcq);
        combinedMustPassConfig($this->tutorial, $paper, 20, 7);
        combinedMustPassMarks($this->tutorial, $paper, $student, 15);
    }

    app(CalculateExamRankings::class)->execute($this->annual);

    expect((float) StudentMeritRanking::where('student_id', $student->id)->sole()->gpa > 0)->toBe($passes);
})->with([
    'added up' => [MergedComponentPassRule::Combined, true],
    'per paper' => [MergedComponentPassRule::EachPaper, false],
]);
