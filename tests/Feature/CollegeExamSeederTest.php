<?php

use App\Enums\AttendanceMarksMethod;
use App\Enums\ResultComponentSource;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSubjectConfig;
use App\Models\ResultRule;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Support\CommonAttendanceSteps;
use Database\Seeders\ClassSeeder;
use Database\Seeders\ClassSubjectSeeder;
use Database\Seeders\ExamConfigSeeder;
use Database\Seeders\Exams\Class11ExamSeeder;
use Database\Seeders\Exams\Class12ExamSeeder;
use Database\Seeders\Exams\CollegeExamSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StudentAttendanceSeeder;
use Database\Seeders\StudentResultSeeder;
use Database\Seeders\Students\Class11StudentSeeder;
use Database\Seeders\Students\Class12StudentSeeder;
use Database\Seeders\SubjectSeeder;
use Database\Seeders\TeacherSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06'));

    foreach ([
        RoleSeeder::class, UserSeeder::class, TeacherSeeder::class, ClassSeeder::class, SubjectSeeder::class,
        ClassSubjectSeeder::class, Class12StudentSeeder::class, Class11StudentSeeder::class,
        StudentAttendanceSeeder::class, ExamConfigSeeder::class,
    ] as $seeder) {
        $this->seed($seeder);
    }
});

function collegeExam(string $className, string $examTypeName): Exam
{
    return Exam::query()
        ->where('class_id', Classes::where('name', $className)->value('id'))
        ->whereHas('examType', fn ($examTypes) => $examTypes->where('name', $examTypeName))
        ->sole();
}

function collegeConfig(Exam $exam, string $subjectName): ExamSubjectConfig
{
    return ExamSubjectConfig::where('exam_id', $exam->id)->where('subject_id', Subject::where('name', $subjectName)->value('id'))->sole();
}

/**
 * Students of the exam who pass every subject they sat - by each part's own pass mark.
 *
 * @return Collection<int, int> student ids
 */
function studentsFailingAnySubject(Exam $exam): Collection
{
    $configs = ExamSubjectConfig::where('exam_id', $exam->id)->get()->keyBy('subject_id');

    return StudentResult::where('exam_id', $exam->id)->get()
        ->filter(function (StudentResult $result) use ($configs): bool {
            $config = $configs->get($result->subject_id);

            return $result->is_absent
                || (float) $result->written_marks < (float) $config->written_pass_mark
                || ($config->mcq_total !== null && (float) $result->mcq_marks < (float) $config->mcq_pass_mark);
        })
        ->pluck('student_id')
        ->unique();
}

it('seeds class 11 tutorial and half yearly for this session, published, in october and november', function () {
    $this->seed(Class11ExamSeeder::class);

    $tutorial = collegeExam('Class 11', 'Tutorial');
    $halfYearly = collegeExam('Class 11', 'Half Yearly');

    expect($tutorial->session_year)->toBe(2026)
        ->and($tutorial->start_date->format('Y-m'))->toBe('2026-10')
        ->and($halfYearly->start_date->format('Y-m'))->toBe('2026-11')
        ->and($tutorial->is_published)->toBeTrue()
        ->and($halfYearly->is_published)->toBeTrue()
        ->and($halfYearly->attendance_from)->toBeNull();
});

it('seeds class 12 tutorial and pre-test for the running college session, counting attendance from its first day', function () {
    $this->seed(Class12ExamSeeder::class);

    $tutorial = collegeExam('Class 12', 'Tutorial');
    $preTest = collegeExam('Class 12', 'Pre-test');

    expect($tutorial->session_year)->toBe(2026)
        ->and($preTest->session_year)->toBe(2026)
        ->and($tutorial->start_date->format('Y-m'))->toBe('2026-09')
        ->and($preTest->start_date->format('Y-m'))->toBe('2026-10')
        ->and($preTest->attendance_from)->toBeNull()
        ->and($preTest->is_published)->toBeTrue();
});

it('examines every syllabus subject whole, never its papers, on working days only', function () {
    $this->seed(Class11ExamSeeder::class);

    $halfYearly = collegeExam('Class 11', 'Half Yearly');
    $subjectNames = Subject::whereIn('id', ExamSubjectConfig::where('exam_id', $halfYearly->id)->pluck('subject_id'))->pluck('name');

    expect($subjectNames)->toContain('Bangla', 'English', 'Physics', 'Accounting', 'Economics', 'Statistics')
        ->and($subjectNames->filter(fn (string $name): bool => str_contains($name, 'Paper'))->all())->toBe([])
        ->and(ExamSchedule::where('exam_id', $halfYearly->id)->count())->toBe($subjectNames->count())
        ->and(ExamSchedule::where('exam_id', $halfYearly->id)->get()
            ->every(fn (ExamSchedule $schedule): bool => ! in_array($schedule->exam_date->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true)))->toBeTrue();
});

it('sets tutorial to written 15 and the term exam to 75 for practical subjects, 100 otherwise', function () {
    $this->seed(Class11ExamSeeder::class);

    $tutorial = collegeConfig(collegeExam('Class 11', 'Tutorial'), 'Physics');
    $halfYearly = collegeExam('Class 11', 'Half Yearly');
    $physics = collegeConfig($halfYearly, 'Physics');
    $economics = collegeConfig($halfYearly, 'Economics');
    $english = collegeConfig($halfYearly, 'English');

    expect([$tutorial->written_total, $tutorial->written_pass_mark, $tutorial->mcq_total, (float) $tutorial->total_marks])->toEqual([15, 5, null, 15.0])
        ->and([$physics->written_total, $physics->written_pass_mark, $physics->mcq_total, $physics->mcq_pass_mark, (float) $physics->total_marks])->toEqual([50, 17, 25, 8, 75.0])
        ->and([$economics->written_total, $economics->written_pass_mark, $economics->mcq_total, $economics->mcq_pass_mark, (float) $economics->total_marks])->toEqual([70, 23, 30, 10, 100.0])
        ->and([$english->written_total, $english->written_pass_mark, $english->mcq_total, (float) $english->total_marks])->toEqual([100, 33, null, 100.0]);
});

it('builds each college result from tutorial 15, the term exam 75 and attendance 10 by the common School Settings steps', function (string $className, string $ruleName, string $termName) {
    $this->seed(Class11ExamSeeder::class);
    $this->seed(Class12ExamSeeder::class);

    $rule = ResultRule::where('name', $ruleName)->with(['components.examType', 'classes', 'targetExamType'])->sole();
    $parts = $rule->components->sortBy('sort_order')->values();

    expect($rule->targetExamType->name)->toBe($termName)
        ->and($rule->classes->pluck('name')->all())->toBe([$className])
        ->and($parts->map(fn ($part): float => $part->weight_percent)->all())->toBe([15.0, 75.0, 10.0])
        ->and($parts->every(fn ($part): bool => $part->must_pass))->toBeTrue()
        ->and($parts[0]->examType->name)->toBe('Tutorial')
        ->and($parts[2]->source)->toBe(ResultComponentSource::Attendance)
        ->and($parts[2]->attendance_method)->toBe(AttendanceMarksMethod::Slab)
        ->and($parts[2]->usesCommonAttendanceSteps())->toBeTrue()
        ->and($parts[2]->attendance_slabs)->toBeNull()
        ->and($parts[2]->resolvedAttendanceSlabs(10))->toBe(CommonAttendanceSteps::steps())
        ->and($parts[2]->resolvedPassMarks(10))->toBe(4.0);
})->with([
    'class 11' => ['Class 11', Class11ExamSeeder::RULE_NAME, 'Half Yearly'],
    'class 12' => ['Class 12', Class12ExamSeeder::RULE_NAME, 'Pre-test'],
]);

it('keeps the college classes off the school annual result rule', function () {
    $annual = ResultRule::where('name', 'Annual Result')->with('classes')->sole();

    expect($annual->classes->pluck('name'))->not->toContain('Class 11')
        ->and($annual->classes->pluck('name'))->not->toContain('Class 12');
});

it('passes at least 97% of the class in every tutorial subject', function () {
    $this->seed(Class11ExamSeeder::class);

    $tutorial = collegeExam('Class 11', 'Tutorial');
    $studentCount = StudentResult::where('exam_id', $tutorial->id)->distinct('student_id')->count('student_id');
    $failing = studentsFailingAnySubject($tutorial);

    expect($studentCount)->toBeGreaterThan(0)
        ->and($failing)->not->toBeEmpty()
        ->and(($studentCount - $failing->count()) / $studentCount)->toBeGreaterThanOrEqual(CollegeExamSeeder::TUTORIAL_PASS_SHARE);
});

it('passes about 90% of the class in every term exam subject, with a few absent', function () {
    $this->seed(Class12ExamSeeder::class);

    $preTest = collegeExam('Class 12', 'Pre-test');
    $studentCount = StudentResult::where('exam_id', $preTest->id)->distinct('student_id')->count('student_id');

    expect(($studentCount - studentsFailingAnySubject($preTest)->count()) / $studentCount)->toBeGreaterThanOrEqual(0.85)
        ->and(StudentResult::where('exam_id', $preTest->id)->where('is_absent', true)->count())
        ->toBe((int) round($studentCount * CollegeExamSeeder::TERM_ABSENT_SHARE));
});

it('calculates the term result out of 100 with at least 97% passing attendance, and ranks the class', function () {
    $this->seed(Class11ExamSeeder::class);

    $halfYearly = collegeExam('Class 11', 'Half Yearly');
    $results = StudentResult::where('exam_id', $halfYearly->id)->get();

    $attendanceByStudent = $results->unique('student_id')
        ->mapWithKeys(fn (StudentResult $result): array => [$result->student_id => collect($result->result_breakdown)->firstWhere('source', 'attendance')]);

    expect($results->every(fn (StudentResult $result): bool => (float) $result->final_full_marks === 100.0 && count($result->result_breakdown) === 3))->toBeTrue()
        ->and($attendanceByStudent->filter(fn (array $part): bool => $part['passed'] === true)->count() / $attendanceByStudent->count())
        ->toBeGreaterThanOrEqual(StudentAttendanceSeeder::COLLEGE_ABOVE_MIN_SHARE)
        ->and($attendanceByStudent->contains(fn (array $part): bool => $part['passed'] === false))->toBeTrue()
        ->and(StudentMeritRanking::where('exam_id', $halfYearly->id)->count())->toBe($attendanceByStudent->count());
});

it('does not add exams or marks again on a second run', function () {
    $this->seed(Class11ExamSeeder::class);

    $counts = fn (): array => [Exam::count(), ExamSubjectConfig::count(), ExamSchedule::count(), StudentResult::count(), ResultRule::count()];
    $before = $counts();

    $this->seed(Class11ExamSeeder::class);

    expect($counts())->toBe($before);
});

it('leaves the college exams\' marks to the college seeders', function () {
    $this->seed(Class12ExamSeeder::class);

    $preTest = collegeExam('Class 12', 'Pre-test');
    $before = StudentResult::where('exam_id', $preTest->id)->orderBy('id')->pluck('written_marks', 'id');

    $this->seed(StudentResultSeeder::class);

    expect(StudentResult::where('exam_id', $preTest->id)->orderBy('id')->pluck('written_marks', 'id'))->toEqual($before)
        ->and(StudentProfile::whereIn('id', StudentResult::where('exam_id', $preTest->id)->pluck('student_id'))->pluck('session_year')->unique()->all())->toBe([2026]);
});

it('skips a paper the syllabus still lists next to its main subject', function () {
    $classEleven = Classes::where('name', 'Class 11')->sole();
    $banglaFirst = Subject::where('name', 'Bangla 1st Paper')->sole();
    $banglaFirst->classes()->attach($classEleven->id, ['group_id' => null, 'subject_type' => 'compulsory']);

    $this->seed(Class11ExamSeeder::class);

    expect(ExamSubjectConfig::where('exam_id', collegeExam('Class 11', 'Tutorial')->id)->where('subject_id', $banglaFirst->id)->exists())->toBeFalse()
        ->and(ExamSubjectConfig::where('exam_id', collegeExam('Class 11', 'Tutorial')->id)->where('subject_id', Subject::where('name', 'Bangla')->value('id'))->exists())->toBeTrue();
});
