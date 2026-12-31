<?php

use App\Actions\BuildClassStudentListPdfAction;
use App\Actions\BuildStudentProfilePdfAction;
use App\Actions\ExportStudentsForUpdateAction;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Actions\StudentCertificates\IssueStudentCertificateAction;
use App\Actions\TransferCertificates\IssueTransferCertificateAction;
use App\Actions\UpdateStudentsFromSpreadsheetAction;
use App\Enums\Gender;
use App\Enums\StudentConduct;
use App\Enums\StudentIdCardField;
use App\Enums\StudentListNameLanguage;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Filament\Resources\StudentProfiles\Pages\EditStudentProfile;
use App\Filament\Resources\StudentProfiles\Pages\ViewStudentProfile;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const PARENT_NAMES = [
    'father_name_bn' => 'আব্দুল করিম',
    'father_name' => 'Abdul Karim',
    'mother_name_bn' => 'ফাতেমা বেগম',
    'mother_name' => 'Fatema Begum',
];

beforeEach(function () {
    Role::findOrCreate('student');
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($this->admin);
    $this->class = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true]);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function parentNamesTestStudent(Classes $class, array $attributes = PARENT_NAMES): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['name' => 'Rafi Ahmed', 'user_type' => UserType::Student, 'is_active' => true])->id,
        'name_bn' => 'রাফি আহমেদ',
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $columns  header => value, added to the columns every row needs
 */
function parentNamesTestFile(array $columns): string
{
    $columns = ['roll_no' => 1, 'name_bn' => 'রাফি আহমেদ', 'name' => 'Rafi Ahmed', 'class' => 'Class 6', 'gender' => 'male', ...$columns];
    $path = tempnam(sys_get_temp_dir(), 'parent-names-test').'.xlsx';

    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(array_keys($columns)));
    $writer->addRow(Row::fromValues(array_values($columns)));
    $writer->close();

    return $path;
}

it('saves the parents names from the form in both languages, each one optional', function (array $names) {
    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            'name_bn' => 'রাফি আহমেদ',
            'roll_no' => 1,
            'session_year' => now()->year,
            'current_class_id' => $this->class->id,
            'gender' => 'male',
            'nationality' => 'Bangladeshi',
            'status' => 'active',
            ...$names,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(StudentProfile::sole()->only(array_keys(PARENT_NAMES)))
        ->toBe([...array_fill_keys(array_keys(PARENT_NAMES), null), ...$names]);
})->with([
    'all four' => [PARENT_NAMES],
    'none' => [[]],
    'only Bangla father' => [['father_name_bn' => 'আব্দুল করিম']],
]);

it('edits and clears the names, and shows both on the profile', function () {
    $student = parentNamesTestStudent($this->class);

    Livewire::test(ViewStudentProfile::class, ['record' => $student->id])->assertSee(array_values(PARENT_NAMES));

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->assertSchemaStateSet(PARENT_NAMES)
        ->fillForm(['father_name_bn' => 'রহিম উদ্দিন', 'mother_name' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->refresh()->only(array_keys(PARENT_NAMES)))
        ->toBe([...PARENT_NAMES, 'father_name_bn' => 'রহিম উদ্দিন', 'mother_name' => null]);
});

it('uses the other language when only one name is recorded', function () {
    $student = new StudentProfile(['father_name' => 'Abdul Karim', 'mother_name_bn' => 'ফাতেমা বেগম']);

    expect($student->fatherNameIn('bn'))->toBe('Abdul Karim')
        ->and($student->motherNameIn('en'))->toBe('ফাতেমা বেগম')
        ->and((new StudentProfile)->fatherNameIn('en'))->toBeNull();
});

it('prints each certificate with the names of its own language', function () {
    $student = parentNamesTestStudent($this->class);
    $content = app(IssueStudentCertificateAction::class)->handle($student, ['issue_date' => '2026-12-20'], $this->admin)->content;

    $certificate = app(IssueTransferCertificateAction::class)->handle($student, [
        'reason' => TransferCertificateReason::GuardianTransfer,
        'conduct' => StudentConduct::Good,
        'leaving_date' => '2026-12-20',
        'issue_date' => '2026-12-20',
    ], $this->admin);

    foreach (['bn' => ['আব্দুল করিম', 'ফাতেমা বেগম', 'Abdul Karim', 'Fatema Begum'], 'en' => ['Abdul Karim', 'Fatema Begum', 'আব্দুল করিম', 'ফাতেমা বেগম']] as $language => [$father, $mother, $otherFather, $otherMother]) {
        app()->setLocale($language);

        foreach ([$content[$language]['body'], view('documents.transfer-certificate', ['certificate' => $certificate->fresh()])->render()] as $html) {
            expect($html)->toContain($father)->toContain($mother)
                ->not->toContain($otherFather)->not->toContain($otherMother);
        }
    }

    $this->get(route('transfer-certificates.verify', ['code' => $certificate->verification_code]))->assertOk()->assertSee('Abdul Karim');
});

it('shows the names on the ID card, profile PDF and student list', function () {
    $student = parentNamesTestStudent($this->class);
    $sections = app(BuildStudentProfilePdfAction::class)->viewData($student)['sections'];

    expect(StudentIdCardField::FatherName->valueFor($student))->toBe('Abdul Karim')
        ->and(StudentIdCardField::MotherName->valueFor($student))->toBe('Fatema Begum')
        ->and($sections['Father'])->toMatchArray(['Name (Bangla)' => 'আব্দুল করিম', 'Name (English)' => 'Abdul Karim'])
        ->and(StudentListNameLanguage::English->inOneCell($student->fatherNameIn(...)))->toBe('Abdul Karim')
        ->and(StudentListNameLanguage::Bangla->inOneCell($student->fatherNameIn(...)))->toBe('আব্দুল করিম')
        ->and(StudentListNameLanguage::Both->inOneCell($student->motherNameIn(...)))->toBe('Fatema Begum / ফাতেমা বেগম')
        ->and(StudentListNameLanguage::Both->inOneCell((new StudentProfile(['father_name' => 'Karim']))->fatherNameIn(...)))->toBe('Karim')
        ->and(StudentListNameLanguage::Both->inOneCell((new StudentProfile)->fatherNameIn(...)))->toBe('-')
        ->and(app(BuildClassStudentListPdfAction::class)->handle($this->class, now()->year, ['father_name', 'mother_name'], nameLanguage: StudentListNameLanguage::Both))->toStartWith('%PDF');
});

it('imports both names from Excel and exports them for update', function () {
    expect(app(ImportStudentsFromSpreadsheetAction::class)->handle(parentNamesTestFile(PARENT_NAMES))['errors'])->toBe([])
        ->and(StudentProfile::sole()->only(array_keys(PARENT_NAMES)))->toBe(PARENT_NAMES);

    $path = tempnam(sys_get_temp_dir(), 'parent-names-export').'.xlsx';
    file_put_contents($path, app(ExportStudentsForUpdateAction::class)->handle($this->class));
    [$headers, $values] = IOFactory::load($path)->getSheetByName('Students')->toArray(null, false, false);

    expect(array_combine($headers, $values))->toMatchArray(PARENT_NAMES);
});

it('sorts the one name of an older Excel file into its own language', function () {
    $result = app(ImportStudentsFromSpreadsheetAction::class)->handle(parentNamesTestFile(['father_name' => 'আব্দুল করিম', 'mother_name' => 'Fatema Begum']));

    expect($result['errors'])->toBe([])
        ->and(StudentProfile::sole()->only(array_keys(PARENT_NAMES)))
        ->toBe(['father_name_bn' => 'আব্দুল করিম', 'father_name' => null, 'mother_name_bn' => null, 'mother_name' => 'Fatema Begum']);
});

it('keeps the names an older update file does not have, but clears a blank cell of a new one', function () {
    $student = parentNamesTestStudent($this->class);
    $update = fn (array $columns): array => app(UpdateStudentsFromSpreadsheetAction::class)->handle(parentNamesTestFile($columns));

    expect($update(['father_name' => 'Karim Uddin', 'mother_name' => 'আমেনা'])['errors'])->toBe([])
        ->and($student->refresh()->only(array_keys(PARENT_NAMES)))
        ->toBe(['father_name_bn' => 'আব্দুল করিম', 'father_name' => 'Karim Uddin', 'mother_name_bn' => 'আমেনা', 'mother_name' => 'Fatema Begum']);

    expect($update([...PARENT_NAMES, 'father_name_bn' => null])['errors'])->toBe([])
        ->and($student->refresh()->father_name_bn)->toBeNull()
        ->and($student->father_name)->toBe('Abdul Karim');
});

it('moves names already written in Bangla to the Bangla columns and back', function () {
    $bangla = parentNamesTestStudent($this->class, ['father_name' => 'মোঃ আব্দুল করিম', 'mother_name' => 'Fatema Begum']);
    $deleted = parentNamesTestStudent($this->class, ['roll_no' => 2, 'mother_name' => 'আমেনা']);
    $deleted->delete();

    $migration = require glob(database_path('migrations/*_move_bangla_parent_names_on_student_profiles.php'))[0];
    $migration->up();

    expect($bangla->refresh()->only(array_keys(PARENT_NAMES)))
        ->toBe(['father_name_bn' => 'মোঃ আব্দুল করিম', 'father_name' => null, 'mother_name_bn' => null, 'mother_name' => 'Fatema Begum'])
        ->and(StudentProfile::withTrashed()->find($deleted->id)->mother_name_bn)->toBe('আমেনা');

    $migration->down();

    expect($bangla->refresh()->father_name)->toBe('মোঃ আব্দুল করিম')
        ->and($bangla->mother_name)->toBe('Fatema Begum');
});
