<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->class = Classes::create(['name' => 'Class 7', 'order' => 7]);
});

/**
 * @param  array<string, mixed>  $profile
 */
function recordTitleTestStudent(int $classId, string $englishName, array $profile = []): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true, 'name' => $englishName])->id,
        'roll_no' => 3,
        'registration_no' => '2413128397',
        'current_class_id' => $classId,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
        ...$profile,
    ]);
}

it('shows the English name in the edit page heading instead of the registration number', function () {
    $student = recordTitleTestStudent($this->class->id, 'Abdur Rahman', ['name_bn' => 'আব্দুর রহমান']);

    $this->actingAs($this->admin)
        ->get(StudentProfileResource::getUrl('edit', ['record' => $student]))
        ->assertOk()
        ->assertSee('Edit Abdur Rahman')
        ->assertDontSee('Edit 2413128397');
});

it('falls back to the Bangla name when the English name is empty', function () {
    $student = recordTitleTestStudent($this->class->id, '', ['name_bn' => 'আব্দুর রহমান']);

    expect(StudentProfileResource::getRecordTitle($student->fresh()))->toBe('আব্দুর রহমান');
});

it('falls back to the registration number when the student has no name', function () {
    $student = recordTitleTestStudent($this->class->id, '');

    expect(StudentProfileResource::getRecordTitle($student->fresh()))->toBe('2413128397');
});
