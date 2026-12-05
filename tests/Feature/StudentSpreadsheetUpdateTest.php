<?php

use App\Actions\CreateStudentProfileAction;
use App\Actions\ExportStudentsForUpdateAction;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Actions\UpdateStudentsFromSpreadsheetAction;
use App\Enums\AddressType;
use App\Enums\OptionalSubjectRole;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\ListStudentProfiles;
use App\Filament\Resources\StudentProfiles\Pages\StudentsByClass;
use App\Models\Classes;
use App\Models\Group;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate('student');
});

/**
 * @param  array<string, mixed>  $data
 */
function createStudentForUpdateTest(array $data): StudentProfile
{
    return app(CreateStudentProfileAction::class)->handle([
        'session_year' => now()->year,
        'gender' => 'male',
        'status' => StudentStatus::Active->value,
        ...$data,
    ]);
}

/**
 * The export's Students sheet as rows keyed by column name.
 *
 * @return array<int, array<string, mixed>>
 */
function exportedStudentRows(string $contents): array
{
    $path = tempnam(sys_get_temp_dir(), 'student-update-read').'.xlsx';
    file_put_contents($path, $contents);

    $rows = IOFactory::load($path)->getSheetByName('Students')->toArray(null, false, false);
    $headers = array_map(fn (string $header): string => rtrim($header, '*'), array_shift($rows));

    return array_values(array_filter(
        array_map(fn (array $row): array => array_combine($headers, $row), $rows),
        fn (array $row): bool => array_filter($row, fn (mixed $value): bool => $value !== null && $value !== '') !== [],
    ));
}

/**
 * Edits cells of the exported file the way a user would in Excel and saves it.
 *
 * @param  array<int, array<string, mixed>>  $changesByRow  Excel row number => column name => new value (null clears the cell)
 */
function editExportedStudentFile(string $contents, array $changesByRow): string
{
    $path = tempnam(sys_get_temp_dir(), 'student-update-edit').'.xlsx';
    file_put_contents($path, $contents);

    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getSheetByName('Students');
    $columnNames = array_keys(ImportStudentsFromSpreadsheetAction::columns());

    foreach ($changesByRow as $rowNumber => $changes) {
        foreach ($changes as $name => $value) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex(array_search($name, $columnNames) + 1).$rowNumber, $value);
        }
    }

    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

/**
 * @param  array<int, array<int, mixed>>  $rows  first row is the header
 */
function makeStudentUpdateTestFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'student-update-test').'.xlsx';

    $writer = new Writer;
    $writer->openToFile($path);

    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return $path;
}

it('exports the current details of the class students with the import columns and dropdowns', function () {
    $class = Classes::create(['name' => 'Update Class 9', 'order' => 9, 'has_group' => true]);
    $sectionA = Section::create(['class_id' => $class->id, 'name' => 'A']);
    $sectionB = Section::create(['class_id' => $class->id, 'name' => 'B']);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $class->groups()->attach($science->id);
    $biology = Subject::create(['name' => 'Biology', 'has_written' => true, 'is_active' => true]);
    $biology->classes()->attach($class->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Optional->value]);

    createStudentForUpdateTest([
        'name_bn' => 'আব্দুর রহমান',
        'name' => 'Abdur Rahman',
        'roll_no' => 2,
        'current_class_id' => $class->id,
        'current_section_id' => $sectionA->id,
        'current_group_id' => $science->id,
        'birth_certificate_no' => '20141234567890123',
        'guardian_phone' => '01712345678',
        'date_of_birth' => '2014-03-21',
        'present_address' => 'Mirpur',
        'same_address' => true,
        'main_optional_subject_ids' => [$biology->id],
    ]);
    createStudentForUpdateTest(['name_bn' => 'ফাতেমা', 'roll_no' => 1, 'current_class_id' => $class->id, 'current_section_id' => $sectionA->id, 'gender' => 'female']);
    createStudentForUpdateTest(['name_bn' => 'অন্য section', 'roll_no' => 1, 'current_class_id' => $class->id, 'current_section_id' => $sectionB->id]);
    createStudentForUpdateTest(['name_bn' => 'Inactive', 'roll_no' => 3, 'current_class_id' => $class->id, 'current_section_id' => $sectionA->id, 'status' => StudentStatus::Inactive->value]);

    $contents = app(ExportStudentsForUpdateAction::class)->handle($class, $sectionA->id);
    $rows = exportedStudentRows($contents);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['name_bn'])->toBe('ফাতেমা')
        ->and($rows[0]['name'])->toBeNull()
        ->and($rows[0]['gender'])->toBe('female')
        ->and($rows[0]['guardian_phone'])->toBeNull()
        ->and($rows[1])->toMatchArray([
            'roll_no' => 2,
            'name_bn' => 'আব্দুর রহমান',
            'name' => 'Abdur Rahman',
            'class' => 'Update Class 9',
            'section' => 'A',
            'group' => 'Science',
            'session_year' => now()->year,
            'gender' => 'male',
            'birth_certificate_no' => '20141234567890123',
            'guardian_phone' => '01712345678',
            'date_of_birth' => '2014-03-21',
            'present_address' => 'Mirpur',
            'permanent_address' => 'Mirpur',
            'main_optional_subject_1' => 'Biology',
            'nationality' => 'Bangladeshi',
        ]);

    expect(exportedStudentRows(app(ExportStudentsForUpdateAction::class)->handle($class)))->toHaveCount(3);

    $path = tempnam(sys_get_temp_dir(), 'student-update-dropdown').'.xlsx';
    file_put_contents($path, $contents);
    $genderColumn = Coordinate::stringFromColumnIndex(array_search('gender', array_keys(ImportStudentsFromSpreadsheetAction::columns())) + 1);

    expect(IOFactory::load($path)->getSheetByName('Students')->getCell("{$genderColumn}2")->getDataValidation()->getType())
        ->toBe(DataValidation::TYPE_LIST);
});

it('updates the students from the edited export, clearing blank cells and keeping the login', function () {
    $class = Classes::create(['name' => 'Update Class 6', 'order' => 6]);
    $section = Section::create(['class_id' => $class->id, 'name' => 'A']);

    $first = createStudentForUpdateTest([
        'name_bn' => 'আব্দুর রহমান',
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'current_section_id' => $section->id,
        'father_name' => 'Old Father',
        'guardian_phone' => '01711111111',
        'present_address' => 'Mirpur',
        'permanent_address' => 'Cumilla',
        'photo' => 'students/photo.jpg',
    ]);
    $second = createStudentForUpdateTest(['name_bn' => 'ফাতেমা', 'roll_no' => 2, 'current_class_id' => $class->id, 'current_section_id' => $section->id, 'gender' => 'female']);

    $first->user->update(['password' => 'my-own-password', 'must_change_password' => false]);

    $path = editExportedStudentFile(app(ExportStudentsForUpdateAction::class)->handle($class), [
        2 => ['name' => 'Abdur Rahman', 'father_name' => null, 'guardian_phone' => null, 'mother_name' => 'Amena', 'blood_group' => 'B+', 'permanent_address' => null],
        3 => ['date_of_birth' => '21/03/2014', 'religion' => 'Muslim'],
    ]);

    $result = app(UpdateStudentsFromSpreadsheetAction::class)->handle($path);

    $first->refresh();
    $second->refresh();

    expect($result)->toBe(['updated' => 2, 'errors' => []])
        ->and(StudentProfile::count())->toBe(2)
        ->and($first->user->name)->toBe('Abdur Rahman')
        ->and($first->name_bn)->toBe('আব্দুর রহমান')
        ->and($first->father_name)->toBeNull()
        ->and($first->guardian_phone)->toBeNull()
        ->and($first->mother_name)->toBe('Amena')
        ->and($first->blood_group->value)->toBe('B+')
        ->and($first->photo)->toBe('students/photo.jpg')
        ->and($first->status)->toBe(StudentStatus::Active)
        ->and(Hash::check('my-own-password', $first->user->password))->toBeTrue()
        ->and($first->user->must_change_password)->toBeFalse()
        ->and($first->addresses()->pluck('address')->all())->toBe(['Mirpur'])
        ->and($second->date_of_birth->toDateString())->toBe('2014-03-21')
        ->and($second->religion->value)->toBe('muslim')
        ->and($second->roll_no)->toBe(2);
});

it('saves the same present and permanent address as one shared address', function () {
    $class = Classes::create(['name' => 'Update Class 6', 'order' => 6]);
    $student = createStudentForUpdateTest(['name_bn' => 'রহিম', 'roll_no' => 1, 'current_class_id' => $class->id, 'present_address' => 'Mirpur', 'same_address' => true]);

    $path = editExportedStudentFile(app(ExportStudentsForUpdateAction::class)->handle($class), []);

    expect(app(UpdateStudentsFromSpreadsheetAction::class)->handle($path)['updated'])->toBe(1);

    $address = $student->addresses()->sole();

    expect($address->type)->toBe(AddressType::Present)
        ->and($address->address)->toBe('Mirpur')
        ->and($address->is_same)->toBeTrue();
});

it('finds students without a section in a class that has no sections', function () {
    $class = Classes::create(['name' => 'Update Class 1', 'order' => 1]);
    $student = createStudentForUpdateTest(['name_bn' => 'রহিম', 'roll_no' => 5, 'current_class_id' => $class->id]);

    $path = makeStudentUpdateTestFile([
        ['roll_no', 'name_bn', 'class', 'section', 'session_year', 'gender', 'father_name'],
        [5, 'রহিম', 'Update Class 1', null, now()->year, 'male', 'Karim'],
    ]);

    expect(app(UpdateStudentsFromSpreadsheetAction::class)->handle($path))->toBe(['updated' => 1, 'errors' => []])
        ->and($student->refresh()->father_name)->toBe('Karim');
});

it('updates nothing and lists every row whose student is not found', function () {
    $class = Classes::create(['name' => 'Update Class 6', 'order' => 6]);
    $section = Section::create(['class_id' => $class->id, 'name' => 'A']);
    $student = createStudentForUpdateTest(['name_bn' => 'রহিম', 'roll_no' => 1, 'current_class_id' => $class->id, 'current_section_id' => $section->id]);

    $path = makeStudentUpdateTestFile([
        ['roll_no', 'name_bn', 'class', 'section', 'session_year', 'gender', 'father_name'],
        [1, 'রহিম', 'Update Class 6', 'A', now()->year, 'male', 'Karim'],
        [9, 'Unknown', 'Update Class 6', 'A', now()->year, 'male', null],
        [1, 'রহিম', 'Update Class 6', null, now()->year, 'male', null],
        [1, 'রহিম', 'Update Class 6', 'A', now()->year - 1, 'male', null],
    ]);

    $result = app(UpdateStudentsFromSpreadsheetAction::class)->handle($path);
    $errors = implode(' | ', $result['errors']);

    expect($result['updated'])->toBe(0)
        ->and($result['errors'])->toHaveCount(3)
        ->and($errors)->toContain('Row 3: roll_no 9-এর কোনো student')
        ->and($errors)->toContain('Row 4: roll_no 1-এর কোনো student')
        ->and($errors)->toContain('Row 5: roll_no 1-এর কোনো student')
        ->and($errors)->not->toContain('Row 2:')
        ->and($student->refresh()->father_name)->toBeNull();
});

it('rejects rows that are ambiguous, repeated, invalid or take another student\'s birth certificate', function () {
    $class = Classes::create(['name' => 'Update Class 12', 'order' => 12]);
    createStudentForUpdateTest(['name_bn' => 'রহিম', 'roll_no' => 1, 'current_class_id' => $class->id]);
    createStudentForUpdateTest(['name_bn' => 'করিম', 'roll_no' => 1, 'current_class_id' => $class->id]);
    createStudentForUpdateTest(['name_bn' => 'সালাম', 'roll_no' => 2, 'current_class_id' => $class->id]);
    createStudentForUpdateTest(['name_bn' => 'জব্বার', 'roll_no' => 3, 'current_class_id' => $class->id, 'birth_certificate_no' => '111']);
    createStudentForUpdateTest(['name_bn' => 'বরকত', 'roll_no' => 4, 'current_class_id' => $class->id]);

    $path = makeStudentUpdateTestFile([
        ['roll_no', 'name_bn', 'class', 'session_year', 'gender', 'birth_certificate_no'],
        [1, 'রহিম', 'Update Class 12', now()->year, 'male', null],
        [2, 'সালাম', 'Update Class 12', now()->year, 'male', null],
        [2, 'সালাম', 'Update Class 12', now()->year, 'male', null],
        [4, 'বরকত', 'Update Class 12', now()->year, 'male', '111'],
        [3, null, 'Update Class 12', now()->year, 'boy', '111'],
    ]);

    $errors = implode(' | ', app(UpdateStudentsFromSpreadsheetAction::class)->handle($path)['errors']);

    expect($errors)->toContain('Row 2: roll_no 1 এই ক্লাস/section ও সেশনে একাধিক student-এর')
        ->and($errors)->toContain('Row 4: এই student এই ফাইলের Row 3-এও আছে')
        ->and($errors)->toContain('Row 5: birth_certificate_no 111 আগে থেকেই জব্বার-এর')
        ->and($errors)->toContain('Row 6: name_bn')
        ->and($errors)->toContain('Row 6: gender "boy"')
        ->and($errors)->not->toContain('Row 3:');
});

it('offers the student update download and upload on the class and all-classes pages', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $class = Classes::create(['name' => 'Update Class 6', 'order' => 6]);
    $student = createStudentForUpdateTest(['name_bn' => 'রহিম', 'roll_no' => 1, 'current_class_id' => $class->id]);

    Livewire::test(ListStudentProfiles::class)
        ->assertActionExists('updateStudents')
        ->callAction('exportStudentsForUpdate', ['class_id' => $class->id])
        ->assertFileDownloaded('students-update-update-class-6.xlsx');

    $path = makeStudentUpdateTestFile([
        ['roll_no', 'name_bn', 'class', 'gender', 'father_name'],
        [1, 'রহিম', null, 'male', 'Karim'],
    ]);

    Livewire::withQueryParams(['classId' => $class->id])
        ->test(StudentsByClass::class)
        ->callAction('exportStudentsForUpdate')
        ->assertFileDownloaded('students-update-update-class-6.xlsx')
        ->callAction('updateStudents', [
            'file' => UploadedFile::fake()->createWithContent('students.xlsx', file_get_contents($path)),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('1 জন student-এর তথ্য আপডেট হয়েছে');

    expect($student->refresh()->father_name)->toBe('Karim');
});

it('keeps the optional subjects of the export when uploaded unchanged', function () {
    $class = Classes::create(['name' => 'Update Class 9', 'order' => 9, 'has_group' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $class->groups()->attach($science->id);
    $biology = Subject::create(['name' => 'Biology', 'has_written' => true, 'is_active' => true]);
    $biology->classes()->attach($class->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Optional->value]);
    $student = createStudentForUpdateTest(['name_bn' => 'রহিম', 'roll_no' => 1, 'current_class_id' => $class->id, 'current_group_id' => $science->id]);

    $path = editExportedStudentFile(app(ExportStudentsForUpdateAction::class)->handle($class), [2 => ['main_optional_subject_1' => 'Biology']]);

    expect(app(UpdateStudentsFromSpreadsheetAction::class)->handle($path)['updated'])->toBe(1)
        ->and($student->optionalSubjects()->where('role', OptionalSubjectRole::MainOptional)->value('subject_id'))->toBe($biology->id);

    $unchangedPath = editExportedStudentFile(app(ExportStudentsForUpdateAction::class)->handle($class), []);

    expect(app(UpdateStudentsFromSpreadsheetAction::class)->handle($unchangedPath)['updated'])->toBe(1)
        ->and($student->optionalSubjects()->count())->toBe(1);
});
