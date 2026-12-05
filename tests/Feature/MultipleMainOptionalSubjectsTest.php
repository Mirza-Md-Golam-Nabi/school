<?php

use App\Actions\BuildStudentImportTemplateAction;
use App\Actions\CalculateExamRankings;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Actions\PromoteStudentsAction;
use App\Actions\ResolveDefaultPromotionOptionalSubjects;
use App\Actions\ResolveEligibleStudentsForSubject;
use App\Enums\OptionalSubjectRole;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\SubjectsRelationManager;
use App\Filament\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Filament\Resources\StudentProfiles\Pages\EditStudentProfile;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Group;
use App\Models\StudentMeritRanking;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('student');
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

/**
 * HSC Humanities: no compulsory group subject, the student picks 3 main
 * subjects and 1 additional one from the group's optional pool.
 *
 * @return array{0: Classes, 1: Group, 2: array<string, Subject>}
 */
function makeHumanitiesCollegeClass(string $className = 'Class 11', int $order = 11): array
{
    $class = Classes::create(['name' => $className, 'order' => $order, 'has_group' => true, 'is_active' => true]);
    $group = Group::firstOrCreate(['name' => 'Humanities'], ['is_active' => true]);
    $class->groups()->attach($group->id, ['main_optional_count' => 3]);

    $subjects = [];

    foreach (['History', 'Civics', 'Economics', 'Logic', 'Geography'] as $name) {
        $subjects[$name] = Subject::firstOrCreate(['name' => $name], ['has_written' => true, 'is_active' => true]);
        $subjects[$name]->classes()->attach($class->id, ['group_id' => $group->id, 'subject_type' => SubjectType::Optional->value]);
    }

    return [$class, $group, $subjects];
}

function makeHumanitiesStudent(Classes $class, Group $group, int $rollNo = 1): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'name_bn' => 'মানবিক ছাত্র',
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_group_id' => $group->id,
        'session_year' => now()->year,
        'gender' => 'male',
        'status' => 'active',
    ]);
}

/**
 * @param  array<int, array<int, mixed>>  $rows  first row is the header
 */
function makeMainOptionalImportFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'main-optional-import').'.xlsx';

    $writer = new Writer;
    $writer->openToFile($path);

    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return $path;
}

/**
 * @return array<string, OptionalSubjectRole>
 */
function optionalRolesOf(StudentProfile $student, Classes $class): array
{
    return StudentOptionalSubject::where('student_id', $student->id)
        ->where('class_id', $class->id)
        ->with('subject')
        ->get()
        ->mapWithKeys(fn (StudentOptionalSubject $choice): array => [$choice->subject->name => $choice->role])
        ->sortKeys()
        ->all();
}

it('saves three main optional subjects and one additional subject on create', function () {
    [$class, $group, $subjects] = makeHumanitiesCollegeClass();

    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            'name_bn' => 'মানবিক ছাত্র',
            'roll_no' => 7,
            'session_year' => now()->year,
            'current_class_id' => $class->id,
            'current_group_id' => $group->id,
            'main_optional_subject_ids' => [$subjects['History']->id, $subjects['Civics']->id, $subjects['Economics']->id],
            'extra_optional_subject_id' => $subjects['Logic']->id,
            'gender' => 'male',
            'nationality' => 'Bangladeshi',
            'status' => 'active',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $student = StudentProfile::where('roll_no', 7)->firstOrFail();

    expect(optionalRolesOf($student, $class))->toBe([
        'Civics' => OptionalSubjectRole::MainOptional,
        'Economics' => OptionalSubjectRole::MainOptional,
        'History' => OptionalSubjectRole::MainOptional,
        'Logic' => OptionalSubjectRole::ExtraOptional,
    ]);
});

it('saves fewer main subjects than the group count, only warning about it', function () {
    [$class, $group, $subjects] = makeHumanitiesCollegeClass();
    $student = makeHumanitiesStudent($class, $group);

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->fillForm(['main_optional_subject_ids' => [$subjects['History']->id]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Main optional subject সম্পূর্ণ হয়নি');

    expect(optionalRolesOf($student, $class))->toBe(['History' => OptionalSubjectRole::MainOptional]);
});

it('removes a dropped main subject and keeps the rest when editing', function () {
    [$class, $group, $subjects] = makeHumanitiesCollegeClass();
    $student = makeHumanitiesStudent($class, $group);

    foreach (['History', 'Civics', 'Economics'] as $name) {
        StudentOptionalSubject::create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'group_id' => $group->id,
            'subject_id' => $subjects[$name]->id,
            'role' => OptionalSubjectRole::MainOptional,
        ]);
    }

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->assertFormSet(fn (array $state): bool => collect($state['main_optional_subject_ids'])->sort()->values()->all()
            === collect([$subjects['History']->id, $subjects['Civics']->id, $subjects['Economics']->id])->sort()->values()->all())
        ->fillForm([
            'main_optional_subject_ids' => [$subjects['History']->id, $subjects['Civics']->id, $subjects['Geography']->id],
            'extra_optional_subject_id' => $subjects['Economics']->id,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(optionalRolesOf($student, $class))->toBe([
        'Civics' => OptionalSubjectRole::MainOptional,
        'Economics' => OptionalSubjectRole::ExtraOptional,
        'Geography' => OptionalSubjectRole::MainOptional,
        'History' => OptionalSubjectRole::MainOptional,
    ]);
});

it('rejects an additional subject that is already one of the main subjects', function () {
    [$class, $group, $subjects] = makeHumanitiesCollegeClass();
    $student = makeHumanitiesStudent($class, $group);

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->fillForm([
            'main_optional_subject_ids' => [$subjects['History']->id, $subjects['Civics']->id, $subjects['Economics']->id],
            'extra_optional_subject_id' => $subjects['Civics']->id,
        ])
        ->call('save')
        ->assertHasFormErrors(['extra_optional_subject_id']);
});

it('warns only when the main subject count does not match the group count', function () {
    [$class, $group] = makeHumanitiesCollegeClass();

    expect(ClassGroup::mainOptionalCountWarning($class->id, $group->id, 3))->toBeNull()
        ->and(ClassGroup::mainOptionalCountWarning($class->id, $group->id, 2))->toContain('3টা')
        ->and(ClassGroup::mainOptionalCountWarning($class->id, null, 0))->toBeNull();

    ClassGroup::where('class_id', $class->id)->update(['main_optional_count' => 0]);

    expect(ClassGroup::mainOptionalCountWarning($class->id, $group->id, 0))->toBeNull();
});

it('sets the main subject count per group from the class subjects page', function () {
    [$class, $group] = makeHumanitiesCollegeClass();
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $class->groups()->attach($science->id);

    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('mainOptionalCount')->table())
        ->assertSchemaStateSet(['counts' => [$science->id => 1, $group->id => 3]])
        ->setActionData(['counts' => [$science->id => 1, $group->id => 4]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(ClassGroup::mainOptionalCount($class->id, $group->id))->toBe(4)
        ->and(ClassGroup::mainOptionalCount($class->id, $science->id))->toBe(1);
});

it('lists the student on the marks sheet of every chosen main subject', function () {
    [$class, $group, $subjects] = makeHumanitiesCollegeClass();
    $student = makeHumanitiesStudent($class, $group);

    foreach (['History', 'Civics'] as $name) {
        StudentOptionalSubject::create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'group_id' => $group->id,
            'subject_id' => $subjects[$name]->id,
            'role' => OptionalSubjectRole::MainOptional,
        ]);
    }

    $eligibility = app(ResolveEligibleStudentsForSubject::class);

    expect($eligibility->execute($class->id, $subjects['History']->id)->pluck('id')->all())->toBe([$student->id])
        ->and($eligibility->execute($class->id, $subjects['Civics']->id)->pluck('id')->all())->toBe([$student->id])
        ->and($eligibility->execute($class->id, $subjects['Logic']->id))->toBeEmpty();
});

it('carries all main subjects over on promotion and saves them for the new class', function () {
    [$fromClass, $group, $subjects] = makeHumanitiesCollegeClass();
    [$toClass] = makeHumanitiesCollegeClass('Class 12', 12);
    $student = makeHumanitiesStudent($fromClass, $group);

    foreach (['History', 'Civics', 'Economics'] as $name) {
        StudentOptionalSubject::create([
            'student_id' => $student->id,
            'class_id' => $fromClass->id,
            'group_id' => $group->id,
            'subject_id' => $subjects[$name]->id,
            'role' => OptionalSubjectRole::MainOptional,
        ]);
    }

    $defaults = app(ResolveDefaultPromotionOptionalSubjects::class)->execute($student, $toClass->id, $group->id);

    expect($defaults['main_optional_subject_ids'])->toHaveCount(3);

    app(PromoteStudentsAction::class)->handle([
        $student->id => [
            'status' => 'promoted',
            'class_id' => $toClass->id,
            'section_id' => null,
            'group_id' => $group->id,
            'roll_no' => 1,
            'remarks' => null,
            ...$defaults,
        ],
    ], null);

    expect(optionalRolesOf($student, $toClass))->toBe([
        'Civics' => OptionalSubjectRole::MainOptional,
        'Economics' => OptionalSubjectRole::MainOptional,
        'History' => OptionalSubjectRole::MainOptional,
    ])->and(optionalRolesOf($student, $fromClass))->toHaveCount(3);
});

/**
 * The HSC Humanities subject-choice sheet: any 3 main subjects and any 1 4th
 * subject, the two lists overlapping on Logic and Geography. Statistics is an
 * "All Groups" 4th subject.
 *
 * @return array{0: Classes, 1: Group, 2: Group, 3: array<string, Subject>}
 */
function makeHumanitiesChoiceSheetClass(): array
{
    $class = Classes::create(['name' => 'Class 11', 'order' => 11, 'has_group' => true, 'is_active' => true]);
    $humanities = Group::create(['name' => 'Humanities', 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $class->groups()->attach($humanities->id, ['main_optional_count' => 3]);
    $class->groups()->attach($science->id, ['main_optional_count' => 1]);

    $subjects = [];
    $attach = function (string $name, ?Group $group, SubjectType $type) use ($class, &$subjects): void {
        $subjects[$name] ??= Subject::create(['name' => $name, 'has_written' => true, 'is_active' => true]);
        $subjects[$name]->classes()->attach($class->id, ['group_id' => $group?->id, 'subject_type' => $type->value]);
    };

    $attach('Bangla', null, SubjectType::Compulsory);

    foreach (['Economics', 'Civics', 'History', 'Islamic History'] as $name) {
        $attach($name, $humanities, SubjectType::MainOnly);
    }

    foreach (['Logic', 'Geography'] as $name) {
        $attach($name, $humanities, SubjectType::Optional);
    }

    $attach('Islamic Studies', $humanities, SubjectType::ExtraOnly);
    $attach('Statistics', null, SubjectType::Optional);
    $attach('Physics', $science, SubjectType::Compulsory);
    $attach('Biology', $science, SubjectType::Optional);

    return [$class, $humanities, $science, $subjects];
}

it('splits the main and 4th subject lists by subject type', function () {
    [$class, $humanities, $science] = makeHumanitiesChoiceSheetClass();

    expect(ClassGroupSubject::mainOptionalSubjectOptions($class->id, $humanities->id)->sort()->values()->all())
        ->toBe(['Civics', 'Economics', 'Geography', 'History', 'Islamic History', 'Logic'])
        ->and(ClassGroupSubject::extraOptionalSubjectOptions($class->id, $humanities->id)->sort()->values()->all())
        ->toBe(['Geography', 'Islamic Studies', 'Logic', 'Statistics'])
        ->and(ClassGroupSubject::mainOptionalSubjectOptions($class->id, $science->id)->values()->all())->toBe(['Biology'])
        ->and(ClassGroupSubject::extraOptionalSubjectOptions($class->id, $science->id)->sort()->values()->all())->toBe(['Biology', 'Statistics']);
});

it('lets a group row override an All Groups row for the same subject', function () {
    [$class, $humanities, $science, $subjects] = makeHumanitiesChoiceSheetClass();

    // Statistics is "All Groups" 4th, but Humanities takes it as a main subject only.
    $subjects['Statistics']->classes()->attach($class->id, ['group_id' => $humanities->id, 'subject_type' => SubjectType::MainOnly->value]);

    expect(ClassGroupSubject::mainOptionalSubjectOptions($class->id, $humanities->id)->values())->toContain('Statistics')
        ->and(ClassGroupSubject::extraOptionalSubjectOptions($class->id, $humanities->id)->values())->not->toContain('Statistics')
        ->and(ClassGroupSubject::extraOptionalSubjectOptions($class->id, $science->id)->values())->toContain('Statistics');
});

it('refuses a Main only subject for All Groups on the class subjects page', function () {
    [$class, , , $subjects] = makeHumanitiesChoiceSheetClass();
    $sociology = Subject::create(['name' => 'Sociology', 'has_written' => true, 'is_active' => true]);

    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class])
        ->callAction(TestAction::make('attach')->table(), [
            'recordId' => [$sociology->id],
            'subject_type' => SubjectType::MainOnly->value,
            'group_id' => null,
        ])
        ->assertHasActionErrors(['subject_type']);

    expect($class->subjects()->whereKey($sociology->id)->exists())->toBeFalse();
});

it('calculates the result of a student with three main subjects and a 4th subject', function () {
    [$class, $humanities, , $subjects] = makeHumanitiesChoiceSheetClass();

    $exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Half Yearly', 'is_active' => true])->id,
        'class_id' => $class->id,
        'session_year' => now()->year,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
        'is_published' => true,
    ]);

    $examSubjects = ['Bangla', 'Economics', 'Civics', 'Logic', 'Islamic Studies'];

    foreach ($examSubjects as $name) {
        ExamSubjectConfig::create(['exam_id' => $exam->id, 'subject_id' => $subjects[$name]->id, 'written_total' => 100, 'total_marks' => 100, 'pass_mark' => 33]);
    }

    $choose = function (StudentProfile $student) use ($class, $humanities, $subjects): void {
        foreach (['Economics', 'Civics', 'Logic'] as $name) {
            StudentOptionalSubject::create(['student_id' => $student->id, 'class_id' => $class->id, 'group_id' => $humanities->id, 'subject_id' => $subjects[$name]->id, 'role' => OptionalSubjectRole::MainOptional]);
        }

        StudentOptionalSubject::create(['student_id' => $student->id, 'class_id' => $class->id, 'group_id' => $humanities->id, 'subject_id' => $subjects['Islamic Studies']->id, 'role' => OptionalSubjectRole::ExtraOptional]);
    };

    $passing = makeHumanitiesStudent($class, $humanities, 1);
    $failing = makeHumanitiesStudent($class, $humanities, 2);
    $choose($passing);
    $choose($failing);

    $marks = [
        $passing->id => ['Bangla' => 80, 'Economics' => 80, 'Civics' => 65, 'Logic' => 75, 'Islamic Studies' => 70],
        // Fails Civics, one of the main subjects - an overall fail, GPA 0.
        $failing->id => ['Bangla' => 80, 'Economics' => 80, 'Civics' => 20, 'Logic' => 75, 'Islamic Studies' => 70],
    ];

    foreach ($marks as $studentId => $subjectMarks) {
        foreach ($subjectMarks as $name => $writtenMarks) {
            StudentResult::create(['exam_id' => $exam->id, 'subject_id' => $subjects[$name]->id, 'class_id' => $class->id, 'student_id' => $studentId, 'written_marks' => $writtenMarks]);
        }
    }

    app(CalculateExamRankings::class)->execute($exam);

    $passingRank = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $passing->id)->first();
    $failingRank = StudentMeritRanking::where('exam_id', $exam->id)->where('student_id', $failing->id)->first();

    // (5.0 + 5.0 + 3.5 + 4.0 + (4.0 - 2)) / 4 = 4.88 - the three main subjects
    // count like compulsory ones; total = 80 + 80 + 65 + 75 + (70 - 40) = 330.
    expect($passingRank->gpa)->toBe(4.88)
        ->and($passingRank->total_marks)->toBe(330.0)
        ->and($failingRank->gpa)->toBe(0.0);
});

/**
 * @return array<int, string>
 */
function mainOptionalImportHeader(int $slots = 3): array
{
    return ['name', 'name_bn', 'roll_no', 'class', 'group', 'gender', 'session_year', ...ImportStudentsFromSpreadsheetAction::mainOptionalColumns($slots), 'extra_optional_subject'];
}

it('imports one main subject per column and warns when the count does not match', function () {
    [$class] = makeHumanitiesChoiceSheetClass();

    $path = makeMainOptionalImportFile([
        mainOptionalImportHeader(),
        ['Rahim', 'রহিম', 1, 'Class 11', 'Humanities', 'male', now()->year, 'Economics', 'civics', 'Logic', 'Islamic Studies'],
        ['Karim', 'করিম', 2, 'Class 11', 'Humanities', 'male', now()->year, 'History', '', '', 'Statistics'],
    ]);

    $result = app(ImportStudentsFromSpreadsheetAction::class)->handle($path);

    expect($result['imported'])->toBe(2)
        ->and($result['errors'])->toBe([])
        ->and($result['warnings'])->toHaveCount(1)
        ->and($result['warnings'][0])->toContain('Row 3');

    expect(optionalRolesOf(StudentProfile::where('roll_no', 1)->firstOrFail(), $class))->toBe([
        'Civics' => OptionalSubjectRole::MainOptional,
        'Economics' => OptionalSubjectRole::MainOptional,
        'Islamic Studies' => OptionalSubjectRole::ExtraOptional,
        'Logic' => OptionalSubjectRole::MainOptional,
    ]);
});

it('rejects comma separated, repeated, wrong-list and old-format main subjects', function (array $mainSubjects, string $extraSubject, string $error) {
    makeHumanitiesChoiceSheetClass();

    $path = makeMainOptionalImportFile([
        mainOptionalImportHeader(),
        ['Rahim', 'রহিম', 1, 'Class 11', 'Humanities', 'male', now()->year, ...$mainSubjects, $extraSubject],
    ]);

    $result = app(ImportStudentsFromSpreadsheetAction::class)->handle($path);

    expect($result['imported'])->toBe(0)
        ->and(implode(' ', $result['errors']))->toContain($error);
    expect(StudentProfile::count())->toBe(0);
})->with([
    'comma in one cell' => [['Economics, Civics', '', ''], '', 'main_optional_subject_1-এ একটাই subject দিন'],
    'same subject twice' => [['Economics', 'Economics', ''], '', 'আগের main subject কলামেও আছে'],
    'a 4th only subject as main' => [['Islamic Studies', '', ''], '', 'main_optional_subject_1 "Islamic Studies"'],
    'a main only subject as 4th' => [['Logic', '', ''], 'Economics', 'extra_optional_subject "Economics"'],
    '4th subject repeats a main one' => [['Logic', '', ''], 'Logic', 'main subject থেকে আলাদা হতে হবে'],
]);

it('refuses an old file with the single comma separated main subject column', function () {
    makeHumanitiesChoiceSheetClass();

    $path = makeMainOptionalImportFile([
        ['name', 'name_bn', 'roll_no', 'class', 'group', 'gender', 'session_year', 'main_optional_subject', 'extra_optional_subject'],
        ['Rahim', 'রহিম', 1, 'Class 11', 'Humanities', 'male', now()->year, 'Economics, Civics, Logic', ''],
    ]);

    $result = app(ImportStudentsFromSpreadsheetAction::class)->handle($path);

    expect($result['imported'])->toBe(0)
        ->and($result['errors'][0])->toContain('ফাইলটা পুরনো');
});

it('gives the demo file one strict dropdown per main subject column, filtered by the row group', function () {
    [$class] = makeHumanitiesChoiceSheetClass();

    $path = tempnam(sys_get_temp_dir(), 'main-optional-template').'.xlsx';
    file_put_contents($path, app(BuildStudentImportTemplateAction::class)->handle($class));

    $spreadsheet = IOFactory::load($path);
    $students = $spreadsheet->getSheetByName(BuildStudentImportTemplateAction::STUDENTS_SHEET);
    $lists = $spreadsheet->getSheetByName(BuildStudentImportTemplateAction::LISTS_SHEET);
    $columnNames = array_keys(ImportStudentsFromSpreadsheetAction::columns());
    $columnOf = fn (string $name): string => Coordinate::stringFromColumnIndex(array_search($name, $columnNames) + 1);
    $validationOf = fn (string $name, int $row = 2): DataValidation => $students->getCell($columnOf($name).$row)->getDataValidation();

    // The largest group count (Humanities, 3) decides the number of main subject columns.
    expect(array_values(array_filter($columnNames, fn (string $name): bool => str_starts_with($name, 'main_optional_subject'))))
        ->toBe(['main_optional_subject_1', 'main_optional_subject_2', 'main_optional_subject_3']);

    foreach (['main_optional_subject_1', 'main_optional_subject_3', 'extra_optional_subject'] as $name) {
        expect($validationOf($name)->getType())->toBe(DataValidation::TYPE_LIST)
            ->and($validationOf($name)->getErrorStyle())->toBe(DataValidation::STYLE_STOP);
    }

    $classCell = '$'.$columnOf('class').'2';
    $groupCell = '$'.$columnOf('group').'2';

    expect($validationOf('main_optional_subject_2')->getFormula1())
        ->toContain('OFFSET(')
        ->toContain("IF({$classCell}=\"\",\"Class 11\",{$classCell})")
        ->toContain("{$groupCell}&\"|main_optional_subject_N\"")
        ->and($validationOf('extra_optional_subject')->getFormula1())->toContain('|extra_optional_subject"');

    // The hidden key/value list holds each group's own subjects, grouped by key.
    $subjectsByKey = collect($lists->toArray())
        ->filter(fn (array $row): bool => is_string($row[array_key_last($row) - 1] ?? null) && str_contains($row[array_key_last($row) - 1], '|'))
        ->groupBy(fn (array $row): string => $row[array_key_last($row) - 1])
        ->map(fn ($rows): array => $rows->pluck(array_key_last($rows->first()))->sort()->values()->all());

    expect($subjectsByKey->get('class 11|humanities|main_optional_subject_n'))->toBe(['Civics', 'Economics', 'Geography', 'History', 'Islamic History', 'Logic'])
        ->and($subjectsByKey->get('class 11|humanities|extra_optional_subject'))->toBe(['Geography', 'Islamic Studies', 'Logic', 'Statistics'])
        ->and($subjectsByKey->get('class 11|science|main_optional_subject_n'))->toBe(['Biology']);
});
