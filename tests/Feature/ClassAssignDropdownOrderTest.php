<?php

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\SubjectsRelationManager;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeDropdownOrderSubject(string $name, int $sortOrder): Subject
{
    return Subject::create(['name' => $name, 'sort_order' => $sortOrder, 'has_mcq' => false, 'has_written' => true, 'has_practical' => false, 'is_active' => true]);
}

beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class Five', 'order' => 5]);
    $this->math = makeDropdownOrderSubject('Mathematics', 1);
    $this->bangla = makeDropdownOrderSubject('Bangla', 2);
    $this->english = makeDropdownOrderSubject('English', 3);
});

it('lists subjects in the assign subject dropdown by English name, ascending', function () {
    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('attach')->table())
        ->assertFormFieldExists(
            'recordId',
            'mountedActionSchema0',
            fn (Select $field): bool => array_keys($field->getOptions()) === [$this->bangla->id, $this->english->id, $this->math->id],
        );
});

it('lists class subjects in the assign teacher dropdown by English name, ascending', function () {
    foreach ([$this->math, $this->bangla, $this->english] as $subject) {
        $this->class->subjects()->attach($subject->id, ['subject_type' => SubjectType::Compulsory]);
    }

    expect(ClassGroupSubject::dropdownOptionsByClass($this->class->id)->keys()->all())
        ->toBe([$this->bangla->id, $this->english->id, $this->math->id]);
});

it('lists teachers in the assign teacher dropdown by name, ascending', function () {
    $teachers = collect(['Rahim', 'Abdul', 'Karim'])->map(fn (string $name): TeacherProfile => TeacherProfile::create([
        'user_id' => User::factory()->create(['name' => $name, 'user_type' => UserType::Teacher, 'is_active' => true])->id,
        'gender' => Gender::Male,
        'status' => EmploymentStatus::Active,
    ]));

    expect(array_values(TeacherProfile::dropdownOptions()))->toBe(['Abdul', 'Karim', 'Rahim'])
        ->and($teachers)->toHaveCount(3);
});

it('lists assigned subjects with General first, then Science, Business Studies, Humanities, each by name', function () {
    $this->class->update(['has_group' => true]);
    $humanities = Group::create(['name' => 'Humanities', 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $businessStudies = Group::create(['name' => 'Business Studies', 'is_active' => true]);

    $physics = makeDropdownOrderSubject('Physics', 4);
    $chemistry = makeDropdownOrderSubject('Chemistry', 5);
    $accounting = makeDropdownOrderSubject('Accounting', 6);
    $history = makeDropdownOrderSubject('History', 7);
    $civics = makeDropdownOrderSubject('Civics', 8);

    $assignments = [
        [$history, $humanities->id], [$physics, $science->id], [$this->math, null],
        [$accounting, $businessStudies->id], [$civics, $humanities->id], [$chemistry, $science->id],
        [$this->english, null], [$this->bangla, null],
    ];

    foreach ($assignments as [$subject, $groupId]) {
        $this->class->subjects()->attach($subject->id, ['subject_type' => SubjectType::Compulsory, 'group_id' => $groupId]);
    }

    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $this->class, 'pageClass' => EditClasses::class])
        ->assertCanSeeTableRecords(collect([
            $this->bangla, $this->english, $this->math,
            $chemistry, $physics,
            $accounting,
            $civics, $history,
        ])->map(fn (Subject $subject): int => ClassGroupSubject::where('subject_id', $subject->id)->sole()->id)->all(), inOrder: true);
});
