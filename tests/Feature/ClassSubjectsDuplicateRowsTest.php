<?php

use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\SubjectsRelationManager;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * A subject can sit in one class syllabus twice: Statistics as an All Groups
 * 4th subject and as a Humanities main subject. Each row is edited and
 * removed on its own.
 */
beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->class = Classes::create(['name' => 'Class 11', 'order' => 11, 'has_group' => true, 'is_active' => true]);
    $this->humanities = Group::create(['name' => 'Humanities', 'is_active' => true]);
    $this->science = Group::create(['name' => 'Science', 'is_active' => true]);
    $this->class->groups()->attach([$this->humanities->id, $this->science->id]);

    // So a subject's id never matches its syllabus row's id by chance.
    Subject::create(['name' => 'Bangla', 'has_written' => true, 'is_active' => true]);

    $this->statistics = Subject::create(['name' => 'Statistics', 'has_written' => true, 'is_active' => true]);
    $this->statistics->classes()->attach($this->class->id, ['group_id' => null, 'subject_type' => SubjectType::ExtraOnly->value]);
    $this->statistics->classes()->attach($this->class->id, ['group_id' => $this->humanities->id, 'subject_type' => SubjectType::MainOnly->value]);

    $this->allGroupsRow = ClassGroupSubject::whereNull('group_id')->sole();
    $this->humanitiesRow = ClassGroupSubject::where('group_id', $this->humanities->id)->sole();
});

function classSubjectsPage(Classes $class): mixed
{
    return Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class]);
}

it('lists each syllabus row of a subject with its own group and type', function () {
    classSubjectsPage($this->class)
        ->assertCanSeeTableRecords([$this->allGroupsRow->id, $this->humanitiesRow->id])
        ->assertTableColumnStateSet('group_name', 'Optional (All Groups)', $this->allGroupsRow->id)
        ->assertTableColumnStateSet('group_name', 'Humanities', $this->humanitiesRow->id)
        ->assertTableColumnStateSet('subject_type', SubjectType::ExtraOnly, $this->allGroupsRow->id)
        ->assertTableColumnStateSet('subject_type', SubjectType::MainOnly, $this->humanitiesRow->id);
});

it('edits only the syllabus row that was picked', function () {
    classSubjectsPage($this->class)
        ->callAction(TestAction::make('edit')->table($this->humanitiesRow->id), [
            'subject_id' => $this->statistics->id,
            'subject_type' => SubjectType::Optional->value,
            'group_id' => $this->humanities->id,
        ])
        ->assertHasNoActionErrors();

    expect($this->humanitiesRow->fresh()->subject_type)->toBe(SubjectType::Optional)
        ->and($this->allGroupsRow->fresh()->subject_type)->toBe(SubjectType::ExtraOnly);
});

it('removes only the syllabus row that was picked', function () {
    classSubjectsPage($this->class)
        ->callAction(TestAction::make('detach')->table($this->humanitiesRow->id));

    expect(ClassGroupSubject::pluck('id')->all())->toBe([$this->allGroupsRow->id]);
});

it('assigns a subject already in the syllabus to another group', function () {
    classSubjectsPage($this->class)
        ->callAction(TestAction::make('attach')->table(), [
            'recordId' => [$this->statistics->id],
            'subject_type' => SubjectType::Optional->value,
            'group_id' => $this->science->id,
        ])
        ->assertHasNoActionErrors();

    expect(ClassGroupSubject::where('subject_id', $this->statistics->id)->count())->toBe(3);
});

it('refuses a subject twice in the same group or twice for all groups', function (?string $group) {
    $groupId = $group === null ? null : $this->{$group}->id;

    classSubjectsPage($this->class)
        ->callAction(TestAction::make('attach')->table(), [
            'recordId' => [$this->statistics->id],
            'subject_type' => SubjectType::Optional->value,
            'group_id' => $groupId,
        ])
        ->assertHasActionErrors(['recordId']);

    expect(ClassGroupSubject::where('subject_id', $this->statistics->id)->count())->toBe(2);
})->with(['all groups' => [null], 'humanities' => ['humanities']]);

it('refuses moving a syllabus row onto another row of the same subject', function () {
    classSubjectsPage($this->class)
        ->callAction(TestAction::make('edit')->table($this->humanitiesRow->id), [
            'subject_id' => $this->statistics->id,
            'subject_type' => SubjectType::ExtraOnly->value,
            'group_id' => null,
        ])
        ->assertHasActionErrors(['subject_id']);

    expect($this->humanitiesRow->fresh()->group_id)->toBe($this->humanities->id);
});

it('bulk removes only the selected syllabus row of a subject', function () {
    classSubjectsPage($this->class)
        ->selectTableRecords([$this->allGroupsRow->id])
        ->callAction(TestAction::make('detach')->table()->bulk());

    expect(ClassGroupSubject::pluck('id')->all())->toBe([$this->humanitiesRow->id]);
});
