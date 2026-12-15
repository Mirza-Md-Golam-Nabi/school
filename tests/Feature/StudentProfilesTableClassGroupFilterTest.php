<?php

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Filament\Resources\StudentProfiles\Pages\StudentsByClass;
use App\Models\Classes;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows the group filter instead of the class filter when browsing a grouped class', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($admin);

    $class = Classes::create(['name' => 'Class 9', 'order' => 9, 'is_active' => true, 'has_group' => true]);

    Livewire::test(StudentsByClass::class, ['classId' => $class->id])
        ->assertTableFilterHidden('current_class_id')
        ->assertTableFilterVisible('current_group_id');
});

it('hides both the class and group filters when browsing a non-grouped class', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($admin);

    $class = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true, 'has_group' => false]);

    Livewire::test(StudentsByClass::class, ['classId' => $class->id])
        ->assertTableFilterHidden('current_class_id')
        ->assertTableFilterHidden('current_group_id');
});

it('shows the class filter (not the group filter) when no specific class is selected', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($admin);

    Livewire::test(StudentsByClass::class, ['classId' => 0])
        ->assertTableFilterVisible('current_class_id')
        ->assertTableFilterHidden('current_group_id');
});

function makeSectionGenderFilterTestStudent(Classes $class, int $rollNo, ?Section $section, Gender $gender): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student])->id,
        'roll_no' => $rollNo,
        'current_class_id' => $class->id,
        'current_section_id' => $section?->id,
        'session_year' => now()->year,
        'gender' => $gender,
        'status' => StudentStatus::Active,
    ]);
}

it('shows the section filter only for a class that has sections, listing just that class\'s sections', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($admin);

    $sectionedClass = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true, 'has_section' => true]);
    $plainClass = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true, 'has_section' => false]);
    Section::create(['class_id' => $sectionedClass->id, 'name' => 'Rose', 'is_active' => true]);
    Section::create(['class_id' => $plainClass->id, 'name' => 'Lily', 'is_active' => true]);

    $component = Livewire::test(StudentsByClass::class, ['classId' => $sectionedClass->id])
        ->assertTableFilterVisible('current_section_id');

    expect($component->instance()->getTable()->getFilter('current_section_id')->getOptions())
        ->toContain('Rose')
        ->not->toContain('Lily');

    Livewire::test(StudentsByClass::class, ['classId' => $plainClass->id])
        ->assertTableFilterHidden('current_section_id');

    Livewire::test(StudentsByClass::class, ['classId' => 0])
        ->assertTableFilterHidden('current_section_id');
});

it('filters a class\'s students by section and by gender', function () {
    $admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($admin);

    $class = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true, 'has_section' => true]);
    $sectionA = Section::create(['class_id' => $class->id, 'name' => 'A', 'is_active' => true]);
    $sectionB = Section::create(['class_id' => $class->id, 'name' => 'B', 'is_active' => true]);

    $maleInA = makeSectionGenderFilterTestStudent($class, 1, $sectionA, Gender::Male);
    $femaleInA = makeSectionGenderFilterTestStudent($class, 2, $sectionA, Gender::Female);
    $maleInB = makeSectionGenderFilterTestStudent($class, 3, $sectionB, Gender::Male);

    Livewire::test(StudentsByClass::class, ['classId' => $class->id])
        ->assertTableFilterVisible('gender')
        ->filterTable('current_section_id', $sectionA->id)
        ->assertCanSeeTableRecords([$maleInA, $femaleInA])
        ->assertCanNotSeeTableRecords([$maleInB])
        ->filterTable('gender', Gender::Male->value)
        ->assertCanSeeTableRecords([$maleInA])
        ->assertCanNotSeeTableRecords([$femaleInA, $maleInB]);
});
