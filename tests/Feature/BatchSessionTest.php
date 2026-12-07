<?php

use App\Actions\CreateStudentProfileAction;
use App\Actions\ExportStudentsForUpdateAction;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Actions\PromoteStudentsAction;
use App\Actions\UpdateStudentsFromSpreadsheetAction;
use App\Enums\BatchYear;
use App\Enums\ClassLevel;
use App\Enums\Gender;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Filament\Resources\StudentProfiles\Pages\EditStudentProfile;
use App\Models\Classes;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use App\Models\TransferCertificate;
use App\Models\User;
use App\Support\AcademicSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    // December: college session 2026 (Jul 2026 - Jun 2027), school session 2026.
    $this->travelTo('2026-12-07 10:00:00');

    Role::findOrCreate('student');

    $this->class8 = Classes::create(['name' => 'Class 8', 'order' => 8, 'level' => ClassLevel::Secondary, 'is_active' => true]);
    $this->class9 = Classes::create(['name' => 'Class 9', 'order' => 9, 'level' => ClassLevel::Secondary, 'has_group' => true, 'batch_year' => BatchYear::First, 'is_active' => true]);
    $this->class10 = Classes::create(['name' => 'Class 10', 'order' => 10, 'level' => ClassLevel::Secondary, 'has_group' => true, 'batch_year' => BatchYear::Second, 'is_active' => true]);
    $this->class11 = Classes::create(['name' => 'Class 11', 'order' => 11, 'level' => ClassLevel::College, 'has_group' => true, 'batch_year' => BatchYear::First, 'is_active' => true]);
    $this->class12 = Classes::create(['name' => 'Class 12', 'order' => 12, 'level' => ClassLevel::College, 'has_group' => true, 'batch_year' => BatchYear::Second, 'is_active' => true]);
});

function makeBatchSessionStudent(Classes $class, int $sessionYear, ?int $batchSessionYear = null, int $rollNo = 1): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student])->id,
        'name_bn' => 'শিক্ষার্থী',
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'session_year' => $sessionYear,
        'batch_session_year' => $batchSessionYear,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

function promoteForBatchSession(StudentProfile $student, string $status, Classes $toClass): StudentProfile
{
    app(PromoteStudentsAction::class)->handle([
        $student->id => [
            'status' => $status,
            'class_id' => $toClass->id,
            'section_id' => null,
            'group_id' => null,
            'roll_no' => $student->roll_no,
            'remarks' => null,
        ],
    ], null);

    return $student->refresh();
}

/**
 * @param  array<int, array<int, mixed>>  $rows  first row is the header
 */
function makeBatchSessionImportFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'batch-session-import').'.xlsx';

    $writer = new Writer;
    $writer->openToFile($path);

    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return $path;
}

it('labels a two-year stage class by its regular batch and other classes by their academic year', function () {
    expect($this->class9->sessionLabel(2026))->toBe('2026-27')
        ->and($this->class10->sessionLabel(2026))->toBe('2025-26')
        ->and($this->class11->sessionLabel(2026))->toBe('2026-27')
        ->and($this->class12->sessionLabel(2026))->toBe('2025-26')
        ->and($this->class8->sessionLabel(2026))->toBe('2026')
        ->and(AcademicSession::optionsFor($this->class12))->toMatchArray([2026 => '2025-26', 2027 => '2026-27']);
});

it("shows a student's fixed batch session, filling the class's regular batch when none is given", function () {
    $class12Student = makeBatchSessionStudent($this->class12, 2026);
    $class8Student = makeBatchSessionStudent($this->class8, 2026);
    $repeater = makeBatchSessionStudent($this->class11, 2026, batchSessionYear: 2025);

    expect($class12Student->batch_session_year)->toBe(2025)
        ->and($class12Student->session_label)->toBe('2025-26')
        ->and($class8Student->batch_session_year)->toBeNull()
        ->and($class8Student->session_label)->toBe('2026')
        ->and($repeater->session_label)->toBe('2025-26');
});

it('keeps the batch session when moving up to the second year or repeating', function () {
    $promoted = promoteForBatchSession(makeBatchSessionStudent($this->class11, 2026), 'promoted', $this->class12);
    $repeated = promoteForBatchSession(makeBatchSessionStudent($this->class11, 2026, rollNo: 2), 'repeated', $this->class11);

    expect($promoted->session_year)->toBe(2027)
        ->and($promoted->batch_session_year)->toBe(2026)
        ->and($promoted->session_label)->toBe('2026-27')
        ->and($repeated->session_year)->toBe(2027)
        ->and($repeated->batch_session_year)->toBe(2026)
        ->and($repeated->session_label)->toBe('2026-27');

    // The repeater moves up with the next batch, still in their own batch.
    expect(promoteForBatchSession($repeated, 'promoted', $this->class12)->batch_session_year)->toBe(2026);
});

it('starts a new batch on entering a stage and drops it on leaving one', function () {
    $intoClass9 = promoteForBatchSession(makeBatchSessionStudent($this->class8, 2026), 'promoted', $this->class9);
    $intoClass11 = promoteForBatchSession(makeBatchSessionStudent($this->class10, 2026, rollNo: 2), 'promoted', $this->class11);
    $intoClass8 = promoteForBatchSession(makeBatchSessionStudent($this->class9, 2026, rollNo: 3), 'repeated', $this->class8);

    expect($intoClass9->batch_session_year)->toBe(2027)
        ->and($intoClass9->session_label)->toBe('2027-28')
        ->and($intoClass11->batch_session_year)->toBe(2027)
        ->and($intoClass8->batch_session_year)->toBeNull();
});

it('works out the academic year from an entered batch session', function () {
    expect($this->class12->sessionColumnsFromEntered(2025))->toBe(['session_year' => 2026, 'batch_session_year' => 2025])
        ->and($this->class11->sessionColumnsFromEntered(2025))->toBe(['session_year' => 2026, 'batch_session_year' => 2025])
        ->and($this->class11->sessionColumnsFromEntered(2026))->toBe(['session_year' => 2026, 'batch_session_year' => 2026])
        ->and($this->class12->sessionColumnsFromEntered(null))->toBe(['session_year' => 2026, 'batch_session_year' => 2025])
        ->and($this->class8->sessionColumnsFromEntered(2026))->toBe(['session_year' => 2026, 'batch_session_year' => null]);

    // In June 2027 the college session 2026 still runs: a new Class 11 batch
    // admitted early studies in session 2027.
    $this->travelTo('2027-06-10');

    expect($this->class11->sessionColumnsFromEntered(2027))->toBe(['session_year' => 2027, 'batch_session_year' => 2027]);
});

it('takes the batch session from the student form and shows it back on the edit page', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            'name_bn' => 'রাকিব',
            'roll_no' => 7,
            'current_class_id' => $this->class12->id,
        ])
        ->assertSchemaStateSet(['session_year' => 2025])
        ->fillForm(['gender' => 'male'])
        ->call('create')
        ->assertHasNoFormErrors();

    $student = StudentProfile::where('roll_no', 7)->sole();

    expect($student->session_year)->toBe(2026)
        ->and($student->batch_session_year)->toBe(2025);

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->assertSchemaStateSet(['session_year' => 2025])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->refresh()->session_year)->toBe(2026)
        ->and($student->batch_session_year)->toBe(2025);
});

it('keeps the academic year of an SSC batch still sitting its tests when its profile is saved', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $student = makeBatchSessionStudent($this->class10, 2026);

    $this->travelTo('2027-01-20');

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->assertSchemaStateSet(['session_year' => 2025])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->refresh()->session_year)->toBe(2026)
        ->and($student->batch_session_year)->toBe(2025);
});

it('reads the Excel session_year as the batch session for Class 9-12', function () {
    $path = makeBatchSessionImportFile([
        ['name_bn*', 'roll_no*', 'class*', 'session_year', 'gender*'],
        ['দ্বাদশের ছাত্র', 1, 'Class 12', 2025, 'male'],
        ['পুরনো ব্যাচের রিপিটার', 2, 'Class 11', 2025, 'male'],
        ['খালি সেশন', 3, 'Class 12', null, 'male'],
        ['অষ্টমের ছাত্র', 4, 'Class 8', 2026, 'male'],
    ]);

    expect(app(ImportStudentsFromSpreadsheetAction::class)->handle($path)['errors'])->toBe([]);

    $students = StudentProfile::orderBy('roll_no')->get();

    expect($students->map->only(['roll_no', 'session_year', 'batch_session_year'])->all())->toBe([
        ['roll_no' => 1, 'session_year' => 2026, 'batch_session_year' => 2025],
        ['roll_no' => 2, 'session_year' => 2026, 'batch_session_year' => 2025],
        ['roll_no' => 3, 'session_year' => 2026, 'batch_session_year' => 2025],
        ['roll_no' => 4, 'session_year' => 2026, 'batch_session_year' => null],
    ]);
});

it('exports the batch session in the update file and finds the student by it', function () {
    $student = app(CreateStudentProfileAction::class)->handle([
        'name_bn' => 'দ্বাদশের ছাত্র',
        'roll_no' => 5,
        'current_class_id' => $this->class12->id,
        'session_year' => 2026,
        'gender' => 'male',
        'status' => StudentStatus::Active->value,
    ]);

    $path = tempnam(sys_get_temp_dir(), 'batch-session-export').'.xlsx';
    file_put_contents($path, app(ExportStudentsForUpdateAction::class)->handle($this->class12));

    $sheet = IOFactory::load($path)->getSheetByName('Students');
    $headers = array_map(fn (string $header): string => rtrim($header, '*'), $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1')[0]);
    $sessionColumn = array_search('session_year', $headers);
    $nameColumn = array_search('name_bn', $headers);

    expect($sheet->getCell([$sessionColumn + 1, 2])->getValue())->toBe(2025);

    $sheet->setCellValue([$nameColumn + 1, 2], 'নতুন নাম');
    IOFactory::createWriter($sheet->getParent(), 'Xlsx')->save($path);

    expect(app(UpdateStudentsFromSpreadsheetAction::class)->handle($path)['updated'])->toBe(1)
        ->and($student->refresh()->name_bn)->toBe('নতুন নাম')
        ->and($student->session_year)->toBe(2026)
        ->and($student->batch_session_year)->toBe(2025);
});

it('fills the batch session of existing students from their session year, using history for repeaters', function () {
    $class12Student = makeBatchSessionStudent($this->class12, 2026);
    $class11Student = makeBatchSessionStudent($this->class11, 2026, rollNo: 2);
    $repeater = makeBatchSessionStudent($this->class12, 2026, rollNo: 3);
    $alreadyFilled = makeBatchSessionStudent($this->class12, 2026, batchSessionYear: 2023, rollNo: 4);
    $class8Student = makeBatchSessionStudent($this->class8, 2026, rollNo: 5);

    // Data entered before the column existed: no batch session saved yet.
    StudentProfile::whereKey([$class12Student->id, $class11Student->id, $repeater->id])->update(['batch_session_year' => null]);

    foreach ([2024 => PromotionStatus::Repeated, 2025 => PromotionStatus::Promoted] as $year => $status) {
        StudentClassHistory::create(['student_id' => $repeater->id, 'class_id' => $this->class11->id, 'roll_no' => 3, 'session_year' => $year, 'status' => $status]);
    }

    $this->artisan('students:fill-batch-session', ['--dry-run' => true])->assertExitCode(0);

    expect($class12Student->refresh()->batch_session_year)->toBeNull();

    $this->artisan('students:fill-batch-session')->assertExitCode(0);

    expect($class12Student->refresh()->batch_session_year)->toBe(2025)
        ->and($class11Student->refresh()->batch_session_year)->toBe(2026)
        ->and($repeater->refresh()->batch_session_year)->toBe(2024)
        ->and($alreadyFilled->refresh()->batch_session_year)->toBe(2023)
        ->and($class8Student->refresh()->batch_session_year)->toBeNull()
        ->and($class12Student->session_year)->toBe(2026);
});

it('marks Class 9-12 as batch classes when no class has a batch session yet', function () {
    Classes::query()->update(['batch_year' => null]);
    $student = makeBatchSessionStudent($this->class12, 2026);

    $this->artisan('students:fill-batch-session')->assertExitCode(0);

    expect($this->class8->refresh()->batch_year)->toBeNull()
        ->and($this->class9->refresh()->batch_year)->toBe(BatchYear::First)
        ->and($this->class10->refresh()->batch_year)->toBe(BatchYear::Second)
        ->and($this->class11->refresh()->batch_year)->toBe(BatchYear::First)
        ->and($this->class12->refresh()->batch_year)->toBe(BatchYear::Second)
        ->and($student->refresh()->batch_session_year)->toBe(2025);
});

it('prints the batch session on a transfer certificate', function () {
    $certificate = new TransferCertificate(['class_id' => $this->class12->id, 'session_year' => 2026, 'batch_session_year' => 2024]);
    $withoutBatch = new TransferCertificate(['class_id' => $this->class12->id, 'session_year' => 2026]);

    expect($certificate->session_label)->toBe('2024-25')
        ->and($withoutBatch->session_label)->toBe('2025-26');
});
