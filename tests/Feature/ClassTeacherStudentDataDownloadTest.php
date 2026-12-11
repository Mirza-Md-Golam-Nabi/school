<?php

use App\Actions\BuildStudentProfilePdfAction;
use App\Actions\CreateStudentProfileAction;
use App\Actions\ExportStudentsForUpdateAction;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Actions\UpdateStudentsFromSpreadsheetAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentListColumn;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\ViewStudentProfile as AdminViewStudentProfile;
use App\Filament\Teacher\Pages\MyClassStudents;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\ViewStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\Permission;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');
    Role::findOrCreate('student');
    Role::findOrCreate('teacher');
    Permission::firstOrCreate(['name' => 'view_student_profiles', 'guard_name' => 'web']);
});

function dataDownloadTestTeacher(): TeacherProfile
{
    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    $teacher->user->assignRole('teacher');

    return $teacher;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function dataDownloadTestClass(string $name, ?TeacherProfile $teacher, array $attributes = []): Classes
{
    return Classes::create([
        'name' => $name,
        'order' => 6,
        'is_active' => true,
        'class_teacher_id' => $teacher?->id,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $data
 */
function dataDownloadTestStudent(Classes $class, array $data = []): StudentProfile
{
    return app(CreateStudentProfileAction::class)->handle([
        'name' => 'Rahim Uddin',
        'name_bn' => 'রহিম উদ্দিন',
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => 'male',
        'status' => StudentStatus::Active->value,
        ...$data,
    ]);
}

/**
 * The class's export with one cell changed, saved as an upload.
 */
function dataDownloadTestEditedExport(Classes $class, string $column, string $value): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'class-teacher-update').'.xlsx';
    file_put_contents($path, app(ExportStudentsForUpdateAction::class)->handle($class));

    $spreadsheet = IOFactory::load($path);
    $columnIndex = array_search($column, array_keys(ImportStudentsFromSpreadsheetAction::columns())) + 1;
    $spreadsheet->getSheetByName('Students')->setCellValue(Coordinate::stringFromColumnIndex($columnIndex).'2', $value);
    (new Xlsx($spreadsheet))->save($path);

    return UploadedFile::fake()->createWithContent('students.xlsx', file_get_contents($path));
}

it('lets the class teacher download their own class student list pdf but no other class', function () {
    $teacher = dataDownloadTestTeacher();
    $ownClass = dataDownloadTestClass('Class 6', $teacher);
    $otherClass = dataDownloadTestClass('Class 7', dataDownloadTestTeacher());
    dataDownloadTestStudent($ownClass);
    dataDownloadTestStudent($otherClass);

    $this->actingAs($teacher->user);

    $this->get(route('student-list.class.download', ['class' => $ownClass]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('student-list.class.download', ['class' => $otherClass]))->assertForbidden();
});

it('lets the admin and the class teacher download a student profile pdf, and nobody else', function () {
    $teacher = dataDownloadTestTeacher();
    $student = dataDownloadTestStudent(dataDownloadTestClass('Class 6', $teacher));
    $url = route('student-profile.download', ['student' => $student]);

    $admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $admin->givePermissionTo('view_student_profiles');

    $this->actingAs($admin)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="student-profile-'.$student->idCardNumber().'.pdf"');

    $this->actingAs($teacher->user)->get($url)->assertOk();

    $this->actingAs(dataDownloadTestTeacher()->user)->get($url)->assertForbidden();
    $this->actingAs($student->user)->get($url)->assertForbidden();
});

it('fills the profile pdf with the student details, address and subjects', function () {
    $student = dataDownloadTestStudent(dataDownloadTestClass('Class 6', null), [
        'father_name' => 'Karim Uddin',
        'guardian_phone' => '01711111111',
        'present_address' => 'Mirpur, Dhaka',
    ]);

    $html = view('documents.student-profile', app(BuildStudentProfilePdfAction::class)->viewData($student))->render();

    expect($html)
        ->toContain('Student Profile')
        ->toContain('Rahim Uddin')
        ->toContain('রহিম উদ্দিন')
        ->toContain($student->idCardNumber())
        ->toContain('Karim Uddin')
        ->toContain('01711111111')
        ->toContain('Mirpur, Dhaka')
        ->toContain('Compulsory Subjects');
});

it('offers the profile pdf on the admin student view page', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $student = dataDownloadTestStudent(dataDownloadTestClass('Class 6', null));

    Livewire::test(AdminViewStudentProfile::class, ['record' => $student->getRouteKey()])
        ->assertActionExists('downloadStudentProfile')
        ->assertActionHasUrl('downloadStudentProfile', route('student-profile.download', ['student' => $student]));
});

it('lets the class teacher view their own student profile, not another class student', function () {
    $teacher = dataDownloadTestTeacher();
    $student = dataDownloadTestStudent(dataDownloadTestClass('Class 6', $teacher));
    $otherStudent = dataDownloadTestStudent(dataDownloadTestClass('Class 7', dataDownloadTestTeacher()));

    $this->actingAs($teacher->user);

    Livewire::test(ViewStudentProfile::class, ['record' => $student->getRouteKey()])
        ->assertOk()
        ->assertSee('Rahim Uddin')
        ->assertActionHasUrl('downloadStudentProfile', route('student-profile.download', ['student' => $student]));

    $this->get(StudentProfileResource::getUrl('view', ['record' => $otherStudent]))->assertNotFound();
});

it('offers view and profile pdf on each row of the class teacher student list', function () {
    $teacher = dataDownloadTestTeacher();
    $student = dataDownloadTestStudent(dataDownloadTestClass('Class 6', $teacher));

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->assertActionHasUrl(TestAction::make('view')->table($student), StudentProfileResource::getUrl('view', ['record' => $student]))
        ->assertActionHasUrl(TestAction::make('downloadStudentProfile')->table($student), route('student-profile.download', ['student' => $student]));
});

it('sends a one-class teacher straight to their class student list pdf', function () {
    $teacher = dataDownloadTestTeacher();
    $class = dataDownloadTestClass('Class 6', $teacher);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->callAction('downloadStudentList', [
            'columns' => StudentListColumn::defaults(),
            'name_language' => 'en',
            'orientation' => 'L',
        ])
        ->assertHasNoActionErrors()
        ->assertRedirect(route('student-list.class.download', [
            'class' => $class->id,
            'columns' => StudentListColumn::defaults(),
            'orientation' => 'L',
            'name_language' => 'en',
        ]));
});

it('makes a teacher of several classes pick one of their own classes for the student list', function () {
    $teacher = dataDownloadTestTeacher();
    dataDownloadTestClass('Class 6', $teacher);
    $secondClass = dataDownloadTestClass('Class 7', $teacher);
    $otherClass = dataDownloadTestClass('Class 8', dataDownloadTestTeacher());

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->callAction('downloadStudentList', ['class_id' => $otherClass->id, 'name_language' => 'en', 'orientation' => 'P'])
        ->assertHasActionErrors(['class_id']);

    Livewire::test(MyClassStudents::class)
        ->callAction('downloadStudentList', ['class_id' => $secondClass->id, 'name_language' => 'en', 'orientation' => 'P'])
        ->assertHasNoActionErrors()
        ->assertRedirect(route('student-list.class.download', [
            'class' => $secondClass->id,
            'columns' => StudentListColumn::defaults(),
            'orientation' => 'P',
            'name_language' => 'en',
        ]));
});

it('lets the class teacher download and upload their class students file', function () {
    $teacher = dataDownloadTestTeacher();
    $class = dataDownloadTestClass('Class 6', $teacher);
    $student = dataDownloadTestStudent($class);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->callAction('exportStudentsForUpdate')
        ->assertFileDownloaded('students-update-class-6.xlsx')
        ->callAction('updateStudents', ['file' => dataDownloadTestEditedExport($class, 'father_name', 'Karim Uddin')])
        ->assertHasNoActionErrors()
        ->assertNotified('1 জন student-এর তথ্য আপডেট হয়েছে');

    expect($student->refresh()->father_name)->toBe('Karim Uddin');
});

it('hides the upload where the admin switched off editing, keeping the download', function () {
    $teacher = dataDownloadTestTeacher();
    dataDownloadTestClass('Class 6', $teacher, ['class_teacher_can_edit_students' => false]);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->assertActionVisible('exportStudentsForUpdate')
        ->assertActionHidden('updateStudents');
});

it('rejects uploaded rows of a class the teacher may not edit', function () {
    $ownClass = dataDownloadTestClass('Class 6', null);
    $otherClass = dataDownloadTestClass('Class 7', null);
    $student = dataDownloadTestStudent($otherClass);

    $file = dataDownloadTestEditedExport($otherClass, 'father_name', 'Changed');

    $result = app(UpdateStudentsFromSpreadsheetAction::class)->handle($file->getRealPath(), null, [$ownClass->id]);

    expect($result['updated'])->toBe(0)
        ->and($result['errors'])->toBe(['Row 2: এই ক্লাসের student আপডেট করার অনুমতি আপনার নেই'])
        ->and($student->refresh()->father_name)->toBeNull();
});

it('only lists the teacher own classes in the students file download', function () {
    $teacher = dataDownloadTestTeacher();
    dataDownloadTestClass('Class 6', $teacher);
    dataDownloadTestClass('Class 7', $teacher);
    $otherClass = dataDownloadTestClass('Class 8', dataDownloadTestTeacher());

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->callAction('exportStudentsForUpdate', ['class_id' => $otherClass->id])
        ->assertHasActionErrors(['class_id']);
});
