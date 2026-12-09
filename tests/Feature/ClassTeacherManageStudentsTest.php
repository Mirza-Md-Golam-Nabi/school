<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Teacher\Pages\MyClassStudents;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\EditStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');
});

function makeManageStudentsTeacher(): TeacherProfile
{
    Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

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
function makeManageStudentsClass(?TeacherProfile $teacher, array $attributes = []): Classes
{
    return Classes::create([
        'name' => 'Class '.fake()->unique()->numberBetween(1, 99),
        'order' => 6,
        'is_active' => true,
        'class_teacher_id' => $teacher?->id,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function makeManageStudentsStudent(Classes $class, array $attributes = []): StudentProfile
{
    return StudentProfile::create([
        'user_id' => makeStudent(['name' => 'Old Name'])->id,
        'name_bn' => 'পুরনো নাম',
        'roll_no' => 1,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
        ...$attributes,
    ]);
}

it('lets the class teacher create and edit students by default', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher)->fresh();
    $student = makeManageStudentsStudent($class);

    expect($class->class_teacher_can_create_students)->toBeTrue()
        ->and($class->class_teacher_can_edit_students)->toBeTrue();

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->assertActionVisible('createStudent')
        ->assertActionVisible(TestAction::make('edit')->table($student));
});

it('hides create and edit when the admin switches them off for the class', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher, [
        'class_teacher_can_create_students' => false,
        'class_teacher_can_edit_students' => false,
    ]);
    $student = makeManageStudentsStudent($class);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->assertActionHidden('createStudent')
        ->assertActionHidden(TestAction::make('edit')->table($student))
        ->assertActionVisible(TestAction::make('resetPassword')->table($student));

    $this->get(StudentProfileResource::getUrl('create'))->assertForbidden();
    $this->get(StudentProfileResource::getUrl('edit', ['record' => $student]))->assertForbidden();
});

it('lets the class teacher add a student to their own class', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher);

    $this->actingAs($teacher->user);

    Livewire::test(CreateStudentProfile::class)
        ->assertSchemaStateSet(['current_class_id' => $class->id])
        ->fillForm([
            'name_bn' => 'নতুন ছাত্র',
            'roll_no' => 7,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(MyClassStudents::getUrl());

    $profile = StudentProfile::query()->where('roll_no', 7)->firstOrFail();

    expect($profile->current_class_id)->toBe($class->id)
        ->and($profile->user->name)->toBe('নতুন ছাত্র')
        ->and(session('generated_student_credentials.student_id'))->toBe($profile->student_id_no);
});

it('does not let the class teacher add a student to another class', function () {
    $teacher = makeManageStudentsTeacher();
    makeManageStudentsClass($teacher);
    $otherClass = makeManageStudentsClass(null);

    $this->actingAs($teacher->user);

    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            'name_bn' => 'নতুন ছাত্র',
            'roll_no' => 7,
            'current_class_id' => $otherClass->id,
        ])
        ->call('create');

    expect(StudentProfile::query()->where('roll_no', 7)->exists())->toBeFalse();
});

it('does not pull a student of another class in through a matching birth certificate number', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher);
    $otherClass = makeManageStudentsClass(null);
    $otherStudent = makeManageStudentsStudent($otherClass, ['birth_certificate_no' => '20120000000001']);

    $this->actingAs($teacher->user);

    Livewire::test(CreateStudentProfile::class)
        ->fillForm([
            'name_bn' => 'নতুন ছাত্র',
            'roll_no' => 7,
            'current_class_id' => $class->id,
            'birth_certificate_no' => '20120000000001',
        ])
        ->call('create')
        ->assertNotified();

    expect($otherStudent->fresh()->current_class_id)->toBe($otherClass->id)
        ->and($otherStudent->user->fresh()->name)->toBe('Old Name');
});

it('lets the class teacher edit a student, status included, but not the Student ID', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher);
    $student = makeManageStudentsStudent($class);
    $studentIdNo = $student->student_id_no;

    $this->actingAs($teacher->user);

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->fillForm([
            'name' => 'New Name',
            'roll_no' => 12,
            'status' => StudentStatus::Inactive->value,
            'student_id_no' => 'HACKED',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(MyClassStudents::getUrl());

    $student->refresh();

    expect($student->user->name)->toBe('New Name')
        ->and($student->roll_no)->toBe(12)
        ->and($student->status)->toBe(StudentStatus::Inactive)
        ->and($student->student_id_no)->toBe($studentIdNo);
});

it('does not let the class teacher move a student into a class they do not teach', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher);
    $otherClass = makeManageStudentsClass(null);
    $student = makeManageStudentsStudent($class);

    $this->actingAs($teacher->user);

    Livewire::test(EditStudentProfile::class, ['record' => $student->id])
        ->fillForm(['current_class_id' => $otherClass->id])
        ->call('save');

    expect($student->fresh()->current_class_id)->toBe($class->id);
});

it('does not open a student of another class for editing', function () {
    $teacher = makeManageStudentsTeacher();
    makeManageStudentsClass($teacher);
    $otherStudent = makeManageStudentsStudent(makeManageStudentsClass(null));

    $this->actingAs($teacher->user);

    $this->get(StudentProfileResource::getUrl('edit', ['record' => $otherStudent]))->assertNotFound();
});

it('lists active students by default and others through the status filter', function () {
    $teacher = makeManageStudentsTeacher();
    $class = makeManageStudentsClass($teacher);
    $active = makeManageStudentsStudent($class);
    $inactive = makeManageStudentsStudent($class, ['roll_no' => 2, 'status' => StudentStatus::Inactive]);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$inactive])
        ->filterTable('status', StudentStatus::Inactive->value)
        ->assertCanSeeTableRecords([$inactive])
        ->assertCanNotSeeTableRecords([$active]);
});
