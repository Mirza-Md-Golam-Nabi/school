<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Teacher\Pages\MyClassStudents;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('teacher');
});

function makeResetTestTeacher(): TeacherProfile
{
    Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);

    $teacher = TeacherProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]);

    $teacher->user->assignRole('teacher');

    return $teacher;
}

function makeResetTestStudent(Classes $class, int $roll = 1): StudentProfile
{
    return StudentProfile::create([
        'user_id' => makeStudent(['password' => 'my-own-password', 'pin' => '1234'])->id,
        'roll_no' => $roll,
        'current_class_id' => $class->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
}

it('lists only the students of the class the teacher is class teacher of', function () {
    $teacher = makeResetTestTeacher();
    $ownClass = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true, 'class_teacher_id' => $teacher->id]);
    $otherClass = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true]);

    $ownStudent = makeResetTestStudent($ownClass);
    $otherStudent = makeResetTestStudent($otherClass);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->assertCanSeeTableRecords([$ownStudent])
        ->assertCanNotSeeTableRecords([$otherStudent]);
});

it('lets the class teacher reset a student password to the default and clear the pin', function () {
    $teacher = makeResetTestTeacher();
    $class = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true, 'class_teacher_id' => $teacher->id]);
    $student = makeResetTestStudent($class);

    $this->actingAs($teacher->user);

    Livewire::test(MyClassStudents::class)
        ->callAction(TestAction::make('resetPassword')->table($student))
        ->assertNotified();

    $user = $student->user->fresh();

    expect(Hash::check('password', $user->password))->toBeTrue()
        ->and($user->pin)->toBeNull();
});

it('hides the page from a teacher who is not a class teacher', function () {
    $teacher = makeResetTestTeacher();
    Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true]);

    $this->actingAs($teacher->user);

    expect(MyClassStudents::canAccess())->toBeFalse();

    $this->get(MyClassStudents::getUrl())->assertForbidden();
});
