<?php

use App\Actions\FindSubjectTypeChangeWarningsAction;
use App\Enums\Gender;
use App\Enums\OptionalSubjectRole;
use App\Enums\StudentStatus;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\SubjectsRelationManager;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Class 11 with a Business Studies and a Science group, and Accounting in the
 * Business Studies syllabus with the given type.
 *
 * @return array{0: Classes, 1: Group, 2: Group, 3: Subject}
 */
function makeTypeChangeClass(SubjectType $accountingType): array
{
    $class = Classes::create(['name' => 'Class 11', 'order' => 11, 'has_group' => true, 'is_active' => true]);
    $business = Group::create(['name' => 'Business Studies', 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $class->groups()->attach([$business->id, $science->id]);

    $accounting = Subject::create(['name' => 'Accounting', 'has_written' => true, 'is_active' => true]);
    $accounting->classes()->attach($class->id, ['group_id' => $business->id, 'subject_type' => $accountingType->value]);

    return [$class, $business, $science, $accounting];
}

function makeTypeChangeStudent(Classes $class, Group $group, StudentStatus $status = StudentStatus::Active): StudentProfile
{
    return StudentProfile::create([
        'user_id' => User::factory()->create(['user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => random_int(1, 999),
        'current_class_id' => $class->id,
        'current_group_id' => $group->id,
        'session_year' => now()->year,
        'gender' => Gender::Male,
        'status' => $status,
    ]);
}

function chooseTypeChangeSubject(StudentProfile $student, Subject $subject, OptionalSubjectRole $role): void
{
    StudentOptionalSubject::create([
        'student_id' => $student->id,
        'class_id' => $student->current_class_id,
        'group_id' => $student->current_group_id,
        'subject_id' => $subject->id,
        'role' => $role,
    ]);
}

function typeChangeWarnings(Classes $class, ?Group $group, Subject $subject, SubjectType $from, SubjectType $to): array
{
    return app(FindSubjectTypeChangeWarningsAction::class)->handle($class->id, $group?->id, $subject, $from, $to);
}

it('warns how many students have not chosen a subject that turns from compulsory to optional', function () {
    [$class, $business, $science, $accounting] = makeTypeChangeClass(SubjectType::Compulsory);
    $chose = makeTypeChangeStudent($class, $business);
    makeTypeChangeStudent($class, $business);
    makeTypeChangeStudent($class, $business);
    makeTypeChangeStudent($class, $business, StudentStatus::Inactive);
    makeTypeChangeStudent($class, $science);
    chooseTypeChangeSubject($chose, $accounting, OptionalSubjectRole::ExtraOptional);

    $warnings = typeChangeWarnings($class, $business, $accounting, SubjectType::Compulsory, SubjectType::Optional);

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0])->toStartWith('2 ')
        ->and($warnings[0])->toContain('Accounting');
});

it('warns how many students lose their 4th subject when it turns compulsory', function () {
    [$class, $business, , $accounting] = makeTypeChangeClass(SubjectType::ExtraOnly);
    foreach (range(1, 2) as $i) {
        chooseTypeChangeSubject(makeTypeChangeStudent($class, $business), $accounting, OptionalSubjectRole::ExtraOptional);
    }
    makeTypeChangeStudent($class, $business);

    $warnings = typeChangeWarnings($class, $business, $accounting, SubjectType::ExtraOnly, SubjectType::Compulsory);

    // The 4th subject count, then the note that the profile / update Excel is blocked until fixed.
    expect($warnings)->toHaveCount(2)
        ->and($warnings[0])->toStartWith('2 ')
        ->and($warnings[0])->toContain('4th subject');
});

it('warns about main and 4th choices the new optional type no longer allows', function () {
    [$class, $business, , $accounting] = makeTypeChangeClass(SubjectType::Optional);
    chooseTypeChangeSubject(makeTypeChangeStudent($class, $business), $accounting, OptionalSubjectRole::MainOptional);
    chooseTypeChangeSubject(makeTypeChangeStudent($class, $business), $accounting, OptionalSubjectRole::ExtraOptional);

    $toExtraOnly = typeChangeWarnings($class, $business, $accounting, SubjectType::Optional, SubjectType::ExtraOnly);
    $toMainOnly = typeChangeWarnings($class, $business, $accounting, SubjectType::Optional, SubjectType::MainOnly);

    expect($toExtraOnly)->toHaveCount(2)
        ->and($toExtraOnly[0])->toContain('main subject')
        ->and($toMainOnly)->toHaveCount(2)
        ->and($toMainOnly[0])->toContain('4th subject');
});

it('gives no warning when no student is affected', function () {
    [$class, $business, , $accounting] = makeTypeChangeClass(SubjectType::Optional);
    chooseTypeChangeSubject(makeTypeChangeStudent($class, $business), $accounting, OptionalSubjectRole::MainOptional);

    expect(typeChangeWarnings($class, $business, $accounting, SubjectType::Optional, SubjectType::MainOnly))->toBe([])
        ->and(typeChangeWarnings($class, $business, $accounting, SubjectType::ExtraOnly, SubjectType::Optional))->toBe([])
        ->and(typeChangeWarnings($class, $business, $accounting, SubjectType::Optional, SubjectType::Optional))->toBe([]);
});

it('counts an All Groups row only for the groups without their own row for the subject', function () {
    [$class, $business, $science, $accounting] = makeTypeChangeClass(SubjectType::Optional);
    $accounting->classes()->attach($class->id, ['group_id' => null, 'subject_type' => SubjectType::Compulsory->value]);
    makeTypeChangeStudent($class, $business);
    makeTypeChangeStudent($class, $science);

    $warnings = typeChangeWarnings($class, null, $accounting, SubjectType::Compulsory, SubjectType::ExtraOnly);

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0])->toStartWith('1 ');
});

it('saves the new subject type and shows the warning on the class subjects page', function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
    [$class, $business, , $accounting] = makeTypeChangeClass(SubjectType::ExtraOnly);
    chooseTypeChangeSubject(makeTypeChangeStudent($class, $business), $accounting, OptionalSubjectRole::ExtraOptional);

    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class])
        ->callAction(TestAction::make('edit')->table(ClassGroupSubject::where('subject_id', $accounting->id)->sole()->id), [
            'subject_type' => SubjectType::Compulsory->value,
            'group_id' => $business->id,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('শিক্ষার্থীদের বিষয় বাছাই ঠিক করে দিন');

    expect(ClassGroupSubject::where('subject_id', $accounting->id)->sole()->subject_type)->toBe(SubjectType::Compulsory);
});
