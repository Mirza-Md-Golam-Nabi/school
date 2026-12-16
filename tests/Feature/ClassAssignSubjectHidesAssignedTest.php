<?php

use App\Enums\SubjectType;
use App\Enums\UserType;
use App\Filament\Resources\Classes\Pages\EditClasses;
use App\Filament\Resources\Classes\RelationManagers\SubjectsRelationManager;
use App\Models\Classes;
use App\Models\Group;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Assign Subject-এর তালিকায় বাছাই করা group-এ (বা All Groups / group ছাড়া ক্লাসে)
 * আগেই থাকা subject আসে না, অন্য group-এর subject আসে।
 */
beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->bangla = Subject::create(['name' => 'Bangla', 'has_written' => true, 'is_active' => true]);
    $this->physics = Subject::create(['name' => 'Physics', 'has_written' => true, 'is_active' => true]);
    $this->statistics = Subject::create(['name' => 'Statistics', 'has_written' => true, 'is_active' => true]);
});

/**
 * @return array<int, int>
 */
function assignSubjectOptionIds(Classes $class, ?int $groupId = null): array
{
    $options = [];

    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('attach')->table())
        ->fillForm(['group_id' => $groupId])
        ->assertFormFieldExists('recordId', 'mountedActionSchema0', function (Select $field) use (&$options): bool {
            $options = array_keys($field->getOptions());

            return true;
        });

    return $options;
}

it('leaves subjects already assigned to a class without groups out of the assign dropdown', function () {
    $class = Classes::create(['name' => 'Class Five', 'order' => 5]);
    $class->subjects()->attach($this->bangla->id, ['subject_type' => SubjectType::Compulsory]);

    expect(assignSubjectOptionIds($class))->toBe([$this->physics->id, $this->statistics->id]);
});

it('still lists a subject assigned to another class', function () {
    $other = Classes::create(['name' => 'Class Six', 'order' => 6]);
    $other->subjects()->attach($this->bangla->id, ['subject_type' => SubjectType::Compulsory]);
    $class = Classes::create(['name' => 'Class Five', 'order' => 5]);

    expect(assignSubjectOptionIds($class))->toContain($this->bangla->id);
});

it('leaves out only the subjects already in the picked group', function () {
    $class = Classes::create(['name' => 'Class 11', 'order' => 11, 'has_group' => true, 'is_active' => true]);
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $humanities = Group::create(['name' => 'Humanities', 'is_active' => true]);
    $class->groups()->attach([$science->id, $humanities->id]);

    $class->subjects()->attach($this->bangla->id, ['group_id' => null, 'subject_type' => SubjectType::Compulsory]);
    $class->subjects()->attach($this->physics->id, ['group_id' => $science->id, 'subject_type' => SubjectType::Compulsory]);

    expect(assignSubjectOptionIds($class))->toBe([$this->physics->id, $this->statistics->id])
        ->and(assignSubjectOptionIds($class, $science->id))->toBe([$this->bangla->id, $this->statistics->id])
        ->and(assignSubjectOptionIds($class, $humanities->id))->toBe([$this->bangla->id, $this->physics->id, $this->statistics->id]);
});

it('binds Ctrl/Cmd+Enter to the attach & attach another button', function () {
    $class = Classes::create(['name' => 'Class Five', 'order' => 5]);

    $attachAction = Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('attach')->table())
        ->instance()
        ->getMountedAction();

    $attachAnother = collect($attachAction->getExtraModalFooterActions())
        ->first(fn (Action $footerAction): bool => $footerAction->getName() === 'attachAnother');

    expect($attachAnother?->getKeyBindings())->toBe(['mod+enter']);
});

it('attaches a subject and keeps the modal open with attach another', function () {
    $class = Classes::create(['name' => 'Class Five', 'order' => 5]);

    Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $class, 'pageClass' => EditClasses::class])
        ->mountAction(TestAction::make('attach')->table())
        ->fillForm(['recordId' => [$this->bangla->id], 'subject_type' => SubjectType::Compulsory->value])
        ->callMountedAction(['another' => true])
        ->assertHasNoFormErrors()
        ->assertActionMounted(TestAction::make('attach')->table());

    expect($class->subjects()->pluck('subjects.id')->all())->toBe([$this->bangla->id])
        ->and(assignSubjectOptionIds($class))->not->toContain($this->bangla->id);
});
