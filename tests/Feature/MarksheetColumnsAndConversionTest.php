<?php

use App\Actions\BuildCombinedClassMarksheetPdfAction;
use App\Actions\BuildStudentMarksDetail;
use App\Actions\CalculateExamRankings;
use App\Actions\GenerateMarksheetsForExamAction;
use App\Actions\ImportExamMarksFromSpreadsheetAction;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\MarksheetBundleType;
use App\Enums\MarksheetColumn;
use App\Enums\MarksheetLogoPosition;
use App\Enums\MarksheetOrientation;
use App\Enums\SubjectType;
use App\Filament\Pages\SchoolSettings;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Jobs\GenerateMarksheetPdfJob;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Models\ResultRule;
use App\Models\SchoolSetting;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use App\Support\MarksheetLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const MARKSHEET_LAYOUT_TEST_SESSION = 2027;

function layoutTestExamType(string $name): ExamType
{
    $examType = ExamType::create(['name' => $name, 'is_active' => true]);
    ExamTypeConfig::create(['exam_type_id' => $examType->id, 'type' => ExamConfigType::Main, 'count_method' => CountMethod::All]);

    return $examType;
}

function layoutTestExam(Classes $class, ExamType $examType, string $startDate): Exam
{
    return Exam::create([
        'exam_type_id' => $examType->id,
        'class_id' => $class->id,
        'session_year' => MARKSHEET_LAYOUT_TEST_SESSION,
        'start_date' => $startDate,
        'end_date' => date('Y-m-d', strtotime("{$startDate} +1 day")),
        'is_published' => false,
    ]);
}

/**
 * @param  array<string, float>  $totals  part => total, e.g. ['written' => 70, 'mcq' => 30]
 * @param  array<string, float>  $marks  part => marks
 */
function layoutTestMarks(Exam $exam, Subject $subject, StudentProfile $student, array $totals, array $marks): void
{
    ExamSubjectConfig::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'written_total' => $totals['written'] ?? null,
        'mcq_total' => $totals['mcq'] ?? null,
        'total_marks' => array_sum($totals),
        'pass_mark' => round(array_sum($totals) * 0.33),
    ]);

    StudentResult::create([
        'exam_id' => $exam->id,
        'subject_id' => $subject->id,
        'class_id' => $exam->class_id,
        'student_id' => $student->id,
        'written_marks' => $marks['written'] ?? null,
        'mcq_marks' => $marks['mcq'] ?? null,
    ]);
}

/**
 * 1st Semester 25% + 2nd Semester 25% + Final 50%, out of 100: the
 * student scores 80/100 and 72/100 in the semesters and CQ 50 + MCQ 30
 * in the Final - 20 + 18 + 40 = 78.
 *
 * @return array{class: Classes, student: StudentProfile, final: Exam, ranking: StudentMeritRanking}
 */
function layoutTestSemesterResult(): array
{
    $class = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $student = StudentProfile::create([
        'user_id' => User::factory()->create()->id,
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => MARKSHEET_LAYOUT_TEST_SESSION,
        'gender' => 'male',
        'status' => 'active',
    ]);
    $bangla = Subject::create(['name' => 'Bangla', 'has_mcq' => true, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $bangla->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    $firstSemester = layoutTestExamType('1st Semester');
    $secondSemester = layoutTestExamType('2nd Semester');
    $final = layoutTestExamType('Final');

    $rule = ResultRule::factory()->create(['name' => 'Final rule', 'target_exam_type_id' => $final->id, 'full_marks' => 100, 'show_on_marksheet' => true]);
    $rule->classes()->attach($class);
    $rule->components()->create(['exam_type_id' => $firstSemester->id, 'weight_percent' => 25, 'sort_order' => 0]);
    $rule->components()->create(['exam_type_id' => $secondSemester->id, 'weight_percent' => 25, 'sort_order' => 1]);
    $rule->components()->create(['exam_type_id' => $final->id, 'weight_percent' => 50, 'sort_order' => 2]);

    $finalExam = layoutTestExam($class, $final, MARKSHEET_LAYOUT_TEST_SESSION.'-11-01');
    layoutTestMarks(layoutTestExam($class, $firstSemester, MARKSHEET_LAYOUT_TEST_SESSION.'-03-01'), $bangla, $student, ['written' => 100], ['written' => 80]);
    layoutTestMarks(layoutTestExam($class, $secondSemester, MARKSHEET_LAYOUT_TEST_SESSION.'-07-01'), $bangla, $student, ['written' => 100], ['written' => 72]);
    layoutTestMarks($finalExam, $bangla, $student, ['written' => 70, 'mcq' => 30], ['written' => 50, 'mcq' => 30]);

    app(CalculateExamRankings::class)->execute($finalExam);

    return [
        'class' => $class,
        'student' => $student,
        'final' => $finalExam,
        'ranking' => StudentMeritRanking::where('exam_id', $finalExam->id)->sole(),
    ];
}

function layoutTestRender(StudentMeritRanking $ranking, ?string $orientation = null): string
{
    $marksheet = Marksheet::firstOrCreate(['student_id' => $ranking->student_id, 'exam_id' => $ranking->exam_id]);
    ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)->handle($ranking);

    return view('documents.marksheet', compact('marksheet', 'rows', 'summary', 'orientation'))->render();
}

/**
 * The text of the marks table's header and body, tags stripped and spaces squeezed.
 */
function layoutTestTableText(string $html): string
{
    preg_match('/<table class="subjects">(.*?)<\/table>/s', $html, $match);

    return trim(preg_replace('/\s+/', ' ', strip_tags($match[1] ?? '')));
}

it('names a column from the class, then the school, then its built-in name - in বাংলা the বাংলা name first', function () {
    $class = Classes::create(['name' => 'Class 6', 'order' => 6]);

    expect(MarksheetLayout::label(MarksheetColumn::Written, $class))->toBe('CQ');

    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode(['written' => ['label' => 'Creative', 'label_bn' => 'সৃজনশীল', 'hidden' => false]]));
    expect(MarksheetLayout::label(MarksheetColumn::Written, $class))->toBe('Creative');

    $class->update(['marksheet_settings' => ['columns' => ['written' => ['label' => 'Written', 'label_bn' => '']]]]);
    expect(MarksheetLayout::label(MarksheetColumn::Written, $class->refresh()))->toBe('Written')
        ->and(MarksheetLayout::label(MarksheetColumn::Written))->toBe('Creative');

    App::setLocale('bn');

    // The class's English name wins over the school's বাংলা name; the
    // built-in names are translated.
    expect(MarksheetLayout::label(MarksheetColumn::Written, $class))->toBe('Written')
        ->and(MarksheetLayout::label(MarksheetColumn::Written))->toBe('সৃজনশীল')
        ->and(MarksheetLayout::label(MarksheetColumn::Converted))->toBe('রূপান্তরিত');
});

it('hides a column for the school unless a class shows it, and picks the orientation the same way', function () {
    $class = Classes::create(['name' => 'Class 6', 'order' => 6]);

    expect(MarksheetLayout::isVisible(MarksheetColumn::Best, $class))->toBeTrue()
        ->and(MarksheetLayout::orientation($class))->toBe(MarksheetOrientation::Portrait);

    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode(['best' => ['hidden' => true]]));
    SchoolSetting::set(MarksheetLayout::ORIENTATION_SETTING, 'L');

    expect(MarksheetLayout::isVisible(MarksheetColumn::Best, $class))->toBeFalse()
        ->and(MarksheetLayout::orientation($class))->toBe(MarksheetOrientation::Landscape);

    $class->update(['marksheet_settings' => ['columns' => ['best' => ['visibility' => MarksheetLayout::CLASS_SHOW]], 'orientation' => 'P']]);

    expect(MarksheetLayout::isVisible(MarksheetColumn::Best, $class->refresh()))->toBeTrue()
        ->and(MarksheetLayout::orientation($class))->toBe(MarksheetOrientation::Portrait);
});

it('saves the column names, hidden columns and orientation from institute settings', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create()));

    Livewire::test(SchoolSettings::class)
        ->fillForm([
            'school_name' => 'Test School',
            'marksheet_columns.written.label' => 'Creative',
            'marksheet_columns.written.label_bn' => 'সৃজনশীল',
            'marksheet_columns.best.hidden' => true,
            'marksheet_columns.exam_total.out_of' => true,
            'marksheet_columns.converted.fractions' => false,
            'marksheet_use_logo' => true,
            MarksheetLayout::LOGO_POSITION_SETTING => MarksheetLogoPosition::Left->value,
            MarksheetLayout::ORIENTATION_SETTING => MarksheetOrientation::Landscape->value,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(MarksheetLayout::label(MarksheetColumn::Written))->toBe('Creative')
        ->and(MarksheetLayout::isVisible(MarksheetColumn::Best))->toBeFalse()
        ->and(MarksheetLayout::isVisible(MarksheetColumn::Grade))->toBeTrue()
        ->and(MarksheetLayout::showsOutOf(MarksheetColumn::ExamTotal))->toBeTrue()
        ->and(MarksheetLayout::showsOutOf(MarksheetColumn::Converted))->toBeFalse()
        ->and(MarksheetLayout::showsFractions(MarksheetColumn::Converted))->toBeFalse()
        ->and(MarksheetLayout::showsFractions(MarksheetColumn::PartConverted))->toBeTrue()
        ->and(MarksheetLayout::logoPosition())->toBe(MarksheetLogoPosition::Left)
        ->and(MarksheetLayout::orientation())->toBe(MarksheetOrientation::Landscape);
});

it('saves a class\'s own marksheet columns and orientation', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create()));
    $class = Classes::create(['name' => 'Class 6', 'order' => 6, 'has_section' => false, 'has_group' => false, 'is_active' => true]);

    Livewire::test(EditClasses::class, ['record' => $class->id])
        ->fillForm([
            'marksheet_settings.columns.mcq.label' => 'Objective',
            'marksheet_settings.columns.best.visibility' => MarksheetLayout::CLASS_HIDE,
            'marksheet_settings.columns.part_converted.out_of' => MarksheetLayout::CLASS_SHOW,
            'marksheet_settings.columns.part_converted.fractions' => MarksheetLayout::CLASS_HIDE,
            'marksheet_settings.orientation' => MarksheetOrientation::Landscape->value,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $class->refresh();

    expect(MarksheetLayout::label(MarksheetColumn::Mcq, $class))->toBe('Objective')
        ->and(MarksheetLayout::isVisible(MarksheetColumn::Best, $class))->toBeFalse()
        ->and(MarksheetLayout::showsOutOf(MarksheetColumn::PartConverted, $class))->toBeTrue()
        ->and(MarksheetLayout::showsFractions(MarksheetColumn::PartConverted, $class))->toBeFalse()
        ->and(MarksheetLayout::showsFractions(MarksheetColumn::Converted, $class))->toBeTrue()
        ->and(MarksheetLayout::orientation($class))->toBe(MarksheetOrientation::Landscape);
});

it('prints what the marks are out of only in the columns set to show it, the class before the school', function () {
    ['ranking' => $ranking, 'class' => $class] = layoutTestSemesterResult();

    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode([
        'exam_total' => ['out_of' => true],
        'part_converted' => ['out_of' => true],
    ]));

    expect(layoutTestTableText(layoutTestRender($ranking)))->toContain('Bangla 100 50 30 80/100 40 80 20/25 72 18/25 78');

    $class->update(['marksheet_settings' => ['columns' => [
        'exam_total' => ['out_of' => MarksheetLayout::CLASS_HIDE],
        'converted' => ['out_of' => MarksheetLayout::CLASS_SHOW],
    ]]]);

    expect(layoutTestTableText(layoutTestRender($ranking->fresh())))->toContain('Bangla 100 50 30 80 40/50 80 20/25 72 18/25 78');
});

it('prints the converted marks\' fractions unless the column is set to hide them, the class before the school', function () {
    ['ranking' => $ranking, 'class' => $class] = layoutTestSemesterResult();

    // 2nd Semester 73/100 → 18.25 of 25; Final 50 + 31 = 81 → 40.5 of 50.
    StudentResult::where('exam_id', '!=', $ranking->exam_id)->where('written_marks', 72)->sole()->update(['written_marks' => 73]);
    StudentResult::where('exam_id', $ranking->exam_id)->sole()->update(['mcq_marks' => 31]);
    app(CalculateExamRankings::class)->execute(Exam::find($ranking->exam_id));
    $ranking = StudentMeritRanking::where('exam_id', $ranking->exam_id)->sole();
    $total = rtrim(rtrim(number_format((float) StudentResult::where('exam_id', $ranking->exam_id)->sole()->final_marks, 2, '.', ''), '0'), '.');

    expect(layoutTestTableText(layoutTestRender($ranking)))->toContain("Bangla 100 50 31 81 40.5 80 20 73 18.25 {$total}");

    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode([
        'converted' => ['fractions' => false, 'out_of' => true],
        'part_converted' => ['fractions' => false],
    ]));

    expect(layoutTestTableText(layoutTestRender($ranking->fresh())))->toContain("Bangla 100 50 31 81 41/50 80 20 73 18 {$total}");

    $class->update(['marksheet_settings' => ['columns' => ['part_converted' => ['fractions' => MarksheetLayout::CLASS_SHOW]]]]);

    expect(layoutTestTableText(layoutTestRender($ranking->fresh())))->toContain("Bangla 100 50 31 81 41/50 80 20 73 18.25 {$total}");
});

it('prints a dash for the converted marks of a subject not converted at the rule\'s percentages', function (array $leftOut, string $expected) {
    ['ranking' => $ranking, 'class' => $class, 'student' => $student] = layoutTestSemesterResult();
    $english = Subject::create(['name' => 'English', 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
    $english->classes()->attach($class->id, ['subject_type' => SubjectType::Compulsory->value]);

    foreach (Exam::with('examType')->orderBy('start_date')->get() as $exam) {
        layoutTestMarks($exam, $english, $student, ['written' => 100], ['written' => 60]);

        if (in_array($exam->examType->name, $leftOut, true)) {
            ExamSubjectConfig::where('exam_id', $exam->id)->where('subject_id', $english->id)->sole()->update(['contributes_to_target' => false]);
        }
    }

    app(CalculateExamRankings::class)->execute(Exam::find($ranking->exam_id));
    $ranking = StudentMeritRanking::where('exam_id', $ranking->exam_id)->sole();

    expect(layoutTestTableText(layoutTestRender($ranking)))
        ->toContain('Bangla 100 50 30 80 40 80 20 72 18 78')
        ->toContain($expected);
})->with([
    'every part counted' => [[], 'English 100 60 - 60 30 60 15 60 15 60'],
    'only the exam itself counted' => [['1st Semester', '2nd Semester'], 'English 100 60 - 60 - - - - - 60'],
    'one part left out' => [['1st Semester'], 'English 100 60 - 60 - - - 60 - 60'],
]);

it('hides the other parts\' obtained or converted marks apart from the exam\'s own converted marks', function (string $hidden, string $expected) {
    ['ranking' => $ranking] = layoutTestSemesterResult();

    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode([$hidden => ['hidden' => true]]));

    expect(layoutTestTableText(layoutTestRender($ranking)))->toContain($expected);
})->with([
    'only converted left' => ['part_obtained', 'Bangla 100 50 30 80 40 20 18 78'],
    'only obtained left' => ['part_converted', 'Bangla 100 50 30 80 40 80 72 78'],
    'own converted hidden' => ['converted', 'Bangla 100 50 30 80 80 20 72 18 78'],
]);

it('starts the other parts\' converted column with the name and visibility the shared one had', function () {
    $class = Classes::create(['name' => 'Class 6', 'order' => 6, 'marksheet_settings' => ['columns' => ['converted' => ['label' => 'Weighted', 'visibility' => MarksheetLayout::CLASS_SHOW]]]]);
    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode(['converted' => ['label' => 'Scaled', 'hidden' => true]]));

    /** @var Migration $migration */
    $migration = require glob(database_path('migrations/*_copy_marksheet_converted_column_settings_to_part_converted.php'))[0];
    $migration->up();

    expect(MarksheetLayout::label(MarksheetColumn::PartConverted))->toBe('Scaled')
        ->and(MarksheetLayout::isVisible(MarksheetColumn::PartConverted))->toBeFalse()
        ->and(MarksheetLayout::label(MarksheetColumn::PartConverted, $class->refresh()))->toBe('Weighted')
        ->and(MarksheetLayout::isVisible(MarksheetColumn::PartConverted, $class))->toBeTrue();
});

it('prints the renamed columns and leaves out the hidden ones on the marksheet', function () {
    ['ranking' => $ranking] = layoutTestSemesterResult();

    SchoolSetting::set(MarksheetLayout::COLUMNS_SETTING, json_encode([
        'written' => ['label' => 'Creative'],
        'best' => ['hidden' => true],
    ]));

    $table = layoutTestTableText(layoutTestRender($ranking));

    expect($table)->toContain('Creative')
        ->not->toContain('Best')
        ->not->toContain(' CQ ');
});

it('shows each semester\'s marks and what they converted to, then the final exam\'s parts, total and converted marks', function () {
    ['ranking' => $ranking] = layoutTestSemesterResult();

    $row = app(BuildStudentMarksDetail::class)->handle($ranking)['rows']->first();

    expect($row['total_marks'])->toBe(78.0)
        ->and(collect($row['components'])->map(fn (array $component): array => [$component['name'], $component['is_own'], $component['raw_marks'], $component['raw_total'], $component['marks'], $component['out_of']])->all())
        ->toBe([
            ['1st Semester', false, 80.0, 100.0, 20.0, 25.0],
            ['2nd Semester', false, 72.0, 100.0, 18.0, 25.0],
            ['Final', true, 80.0, 100.0, 40.0, 50.0],
        ]);

    $table = layoutTestTableText(layoutTestRender($ranking, MarksheetOrientation::Landscape->value));

    // Two header rows: the exam / part names, then their columns.
    expect($table)->toContain('Subject Full Marks Final 1st Semester 2nd Semester Marks Best Grade GP CQ MCQ Exam Total Converted Obtained Converted Obtained Converted')
        ->and($table)->toContain('Bangla 100 50 30 80 40 80 20 72 18 78');
});

it('keeps the final exam\'s total and converted marks when the rule hides its other parts', function () {
    ['ranking' => $ranking] = layoutTestSemesterResult();
    ResultRule::query()->update(['show_on_marksheet' => false]);

    $table = layoutTestTableText(layoutTestRender($ranking));

    expect($table)->toContain('Exam Total Converted')
        ->and($table)->toContain('Bangla 100 50 30 80 40 78')
        ->not->toContain('1st Semester');
});

it('prints the marksheet pdf in the orientation chosen when generating, and keeps it on regenerate', function () {
    Storage::fake('local');
    ['ranking' => $ranking] = layoutTestSemesterResult();

    $marksheet = Marksheet::create(['student_id' => $ranking->student_id, 'exam_id' => $ranking->exam_id]);

    (new GenerateMarksheetPdfJob($marksheet->id, 'en', MarksheetOrientation::Landscape->value))->handle();
    expect($marksheet->refresh()->orientation)->toBe('L');

    (new GenerateMarksheetPdfJob($marksheet->id))->handle();
    $pdf = Storage::disk('local')->get($marksheet->refresh()->file_path);

    // A landscape A4 page is 842 points wide and 595 high.
    expect($marksheet->orientation)->toBe('L')
        ->and($pdf)->toMatch('/MediaBox \[0 0 841\.8\d+ 595\.\d+\]/');
});

it('generates the marksheets and bundles in the class\'s orientation unless another is chosen', function () {
    Queue::fake();
    ['class' => $class, 'final' => $final] = layoutTestSemesterResult();
    $class->update(['marksheet_settings' => ['orientation' => 'L']]);

    app(GenerateMarksheetsForExamAction::class)->handle($final->refresh());

    Queue::assertPushed(GenerateMarksheetPdfJob::class, fn (GenerateMarksheetPdfJob $job): bool => $job->orientation === 'L');
    expect(MarksheetBundle::where('exam_id', $final->id)->pluck('orientation')->unique()->all())->toBe(['L']);

    app(GenerateMarksheetsForExamAction::class)->handle($final, orientation: 'P');

    Queue::assertPushed(GenerateMarksheetPdfJob::class, fn (GenerateMarksheetPdfJob $job): bool => $job->orientation === 'P');
    expect(MarksheetBundle::where('exam_id', $final->id)->pluck('orientation')->unique()->all())->toBe(['P'])
        ->and(MarksheetBundle::where('exam_id', $final->id)->first()->isReadyFor('en', 'L'))->toBeFalse();
});

it('builds the combined marksheet pdf in the bundle\'s orientation', function () {
    Storage::fake('local');
    ['final' => $final, 'ranking' => $ranking] = layoutTestSemesterResult();
    Marksheet::create(['student_id' => $ranking->student_id, 'exam_id' => $ranking->exam_id]);

    ['pdf' => $pdf] = app(BuildCombinedClassMarksheetPdfAction::class)->buildBundle($final->refresh(), MarksheetBundleType::All, 'en', 'L');

    expect($pdf)->toMatch('/MediaBox \[0 0 841\.8\d+ 595\.\d+\]/');
});

it('heads the marks spreadsheet with the class\'s part names and still reads a file with the built-in names', function () {
    $class = Classes::create(['name' => 'Class 6', 'order' => 6, 'marksheet_settings' => ['columns' => ['written' => ['label' => 'Creative']]]]);
    $config = new ExamSubjectConfig(['written_total' => 70, 'mcq_total' => 30, 'total_marks' => 100]);

    expect(ImportExamMarksFromSpreadsheetAction::columnsFor($config, false, null, [], $class))
        ->toMatchArray(['mcq_marks' => 'MCQ (30)', 'written_marks' => 'Creative (70)']);

    $headerKeys = (new ReflectionMethod(ImportExamMarksFromSpreadsheetAction::class, 'headerKeys'))
        ->invoke(app(ImportExamMarksFromSpreadsheetAction::class), ['ID', 'CQ (70)', 'MCQ (30)', 'Absent'], ImportExamMarksFromSpreadsheetAction::columnsFor($config, false, null, [], $class));

    expect($headerKeys['keys'])->toBe([1 => 'written_marks', 2 => 'mcq_marks', 3 => 'is_absent'])
        ->and($headerKeys['missing'])->toBe([]);
});
