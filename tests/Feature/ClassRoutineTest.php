<?php

use App\Actions\Routine\AssignRoutineSubstituteAction;
use App\Actions\Routine\AutoFillRoutineAction;
use App\Actions\Routine\CopyRoutineDayAction;
use App\Actions\Routine\PublishRoutineSetAction;
use App\Actions\Routine\ReplicateRoutineSetAction;
use App\Actions\Routine\SaveRoutineCellAction;
use App\Actions\Routine\SaveRoutineSubjectLoadsAction;
use App\Actions\Routine\SwapRoutineCellsAction;
use App\Actions\Routine\SyncRoutineInchargesAction;
use App\Enums\ClassLevel;
use App\Enums\Permissions\RoutinePermission;
use App\Enums\SubjectType;
use App\Enums\WeekDay;
use App\Filament\Resources\RoutineSets\Pages\CreateRoutineSet;
use App\Filament\Resources\RoutineSets\Pages\EditRoutineSet;
use App\Filament\Resources\RoutineSets\Pages\ListRoutineSets;
use App\Filament\Resources\RoutineSets\Pages\ManageRoutine;
use App\Filament\Resources\RoutineSets\Pages\RoutineSubstitutesPage;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Filament\Resources\RoutineSets\Schemas\RoutineSetForm;
use App\Filament\Student\Pages\ClassRoutine;
use App\Filament\Teacher\Pages\MyRoutine;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource as TeacherRoutineSetResource;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\LeaveApplication;
use App\Models\Permission;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\RoutineSubjectLoad;
use App\Models\RoutineSubstitution;
use App\Models\Section;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Support\Routine\OwnRoutine;
use App\Support\Routine\RoutineCellOptions;
use App\Support\Routine\RoutineDays;
use App\Support\Routine\RoutineRows;
use App\Support\Routine\RoutineSubjectProgress;
use App\Support\Routine\RoutineSubstitutes;
use App\Support\Routine\TeacherRoutineSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->year = (int) now()->year;
});

function routineTestClass(string $name, ClassLevel $level = ClassLevel::Secondary, int $order = 1): Classes
{
    return Classes::create(['name' => $name, 'level' => $level, 'order' => $order, 'is_active' => true]);
}

function routineTestTeacher(string $name): TeacherProfile
{
    $teacher = createNoticeTestTeacher();
    $teacher->user->update(['name' => $name]);

    return $teacher->refresh();
}

/**
 * A routine set of the given classes with periods given as [name, start, end, is_break?].
 *
 * @param  list<Classes>  $classes
 * @param  list<array{0: string, 1: string, 2: string, 3?: bool}>  $periods
 * @param  array<string, mixed>  $attributes
 */
function routineTestSet(array $classes, array $periods, array $attributes = []): RoutineSet
{
    $routineSet = RoutineSet::factory()->create($attributes);
    $routineSet->classes()->attach(collect($classes)->pluck('id'));

    foreach ($periods as $index => $period) {
        $routineSet->periods()->create([
            'sort_order' => $index + 1,
            'name' => $period[0],
            'start_time' => $period[1],
            'end_time' => $period[2],
            'is_break' => $period[3] ?? false,
        ]);
    }

    return $routineSet->refresh();
}

function routineTestEntry(RoutineSet $routineSet, RoutinePeriod $period, Classes $class, ?TeacherProfile $teacher, ?Subject $subject = null, WeekDay $day = WeekDay::Saturday, ?Section $section = null): RoutineEntry
{
    return RoutineEntry::create([
        'routine_set_id' => $routineSet->id,
        'routine_period_id' => $period->id,
        'day' => $day,
        'class_id' => $class->id,
        'section_id' => $section?->id,
        'subject_id' => $subject?->id,
        'teacher_id' => $teacher?->id,
    ]);
}

function routineAdmin(): User
{
    $user = User::factory()->create();

    foreach (RoutinePermission::cases() as $permission) {
        Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }

    $user->givePermissionTo(array_map(fn (RoutinePermission $permission): string => $permission->value, RoutinePermission::cases()));

    return $user;
}

it('finds a teacher clash by clock time across routines whose period numbers differ', function () {
    $teacher = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6', ClassLevel::Secondary);
    $two = routineTestClass('Class 2', ClassLevel::Primary);

    $primary = routineTestSet([$two], [['1st', '09:00', '09:35'], ['2nd', '09:35', '10:10'], ['3rd', '10:10', '10:45']]);
    $secondary = routineTestSet([$six], [['1st', '09:40', '10:20'], ['2nd', '10:20', '11:00']]);

    // Primary's 3rd period (10:10-10:45) and Secondary's 2nd (10:20-11:00) overlap.
    $inPrimary = routineTestEntry($primary, $primary->periods[2], $two, $teacher);
    $inSecondary = routineTestEntry($secondary, $secondary->periods[1], $six, $teacher);
    // Secondary's 1st period (09:40-10:20) overlaps Primary's 2nd and 3rd only - Karim is not in them.
    routineTestEntry($secondary, $secondary->periods[0], $six, $teacher, day: WeekDay::Sunday);

    $clashes = TeacherRoutineSchedule::for($secondary)->clashes();

    expect($clashes->keys()->all())->toBe([$inSecondary->id])
        ->and($clashes->get($inSecondary->id)->pluck('id')->all())->toBe([$inPrimary->id])
        ->and(TeacherRoutineSchedule::for($primary)->clashes()->keys()->all())->toBe([$inPrimary->id]);
});

it('does not count back to back periods or other teachers as a clash', function () {
    $karim = routineTestTeacher('Karim');
    $rahim = routineTestTeacher('Rahim');
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);

    routineTestEntry($routine, $routine->periods[0], $six, $karim);
    routineTestEntry($routine, $routine->periods[1], $seven, $karim);
    routineTestEntry($routine, $routine->periods[0], $seven, $rahim);
    routineTestEntry($routine, $routine->periods[0], $six, $karim, day: WeekDay::Sunday);

    expect(TeacherRoutineSchedule::for($routine)->clashes())->toBeEmpty();
});

it('ignores inactive routines and routines of another session', function () {
    $teacher = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);
    $oldRoutine = routineTestSet([$six], [['1st', '10:00', '10:40']], ['is_active' => false]);
    $nextYear = routineTestSet([$six], [['1st', '10:00', '10:40']], ['session_year' => $this->year + 1]);

    routineTestEntry($routine, $routine->periods[0], $six, $teacher);
    routineTestEntry($oldRoutine, $oldRoutine->periods[0], $six, $teacher);
    routineTestEntry($nextYear, $nextYear->periods[0], $six, $teacher);

    expect(TeacherRoutineSchedule::for($routine)->clashes())->toBeEmpty()
        // An inactive routine still sees its own clashes against the active ones.
        ->and(TeacherRoutineSchedule::for($oldRoutine)->clashes())->toHaveCount(1);
});

it('lists busy teachers for a period and counts each teacher\'s daily load', function () {
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);

    $entry = routineTestEntry($routine, $routine->periods[0], $six, $karim);
    routineTestEntry($routine, $routine->periods[1], $seven, $karim);
    routineTestEntry($routine, $routine->periods[0], $seven, $karim, day: WeekDay::Monday);

    $schedule = TeacherRoutineSchedule::for($routine);

    expect($schedule->busyTeachersAt($routine->periods[0], WeekDay::Saturday))->toBe([$karim->id => 'Class 6, 10:00 - 10:40'])
        ->and($schedule->busyTeachersAt($routine->periods[0], WeekDay::Saturday, [$entry->id]))->toBe([])
        ->and($schedule->teacherLoads()->get($karim->id))->toEqual([
            'name' => 'Karim',
            'days' => ['saturday' => 2, 'monday' => 1],
            'total' => 3,
        ]);
});

it('saves a cell, replaces it, and clears it', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $english = Subject::create(['name' => 'English', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);
    $period = $routine->periods[0];
    $action = app(SaveRoutineCellAction::class);

    $action->handle($routine, $period, WeekDay::Sunday, $six, null, [['subject_id' => $math->id, 'teacher_id' => $karim->id]]);
    $action->handle($routine, $period, WeekDay::Sunday, $six, null, [['subject_id' => $english->id, 'teacher_id' => $karim->id]]);

    expect(RoutineEntry::query()->pluck('subject_id')->all())->toBe([$english->id]);

    $action->handle($routine, $period, WeekDay::Sunday, $six, null, [['subject_id' => null, 'teacher_id' => null]]);

    expect(RoutineEntry::count())->toBe(0);
});

it('saves a clashing teacher but reports the clash', function () {
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40']]);
    $existing = routineTestEntry($routine, $routine->periods[0], $seven, $karim);

    $clashes = app(SaveRoutineCellAction::class)->handle($routine, $routine->periods[0], WeekDay::Saturday, $six, null, [['teacher_id' => $karim->id]]);

    expect(RoutineEntry::count())->toBe(2)
        ->and($clashes)->toHaveCount(1)
        ->and($clashes->first()->pluck('id')->all())->toBe([$existing->id]);
});

it('keeps one subject per group in a cell', function () {
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $business = Group::create(['name' => 'Business', 'is_active' => true]);
    $physics = Subject::create(['name' => 'Physics', 'is_active' => true]);
    $accounting = Subject::create(['name' => 'Accounting', 'is_active' => true]);
    $nine = routineTestClass('Class 9');
    $nine->update(['has_group' => true]);
    $nine->groups()->attach([$science->id, $business->id]);
    $routine = routineTestSet([$nine], [['1st', '10:00', '10:40']]);
    $action = app(SaveRoutineCellAction::class);

    $action->handle($routine, $routine->periods[0], WeekDay::Saturday, $nine, null, [
        ['group_id' => $science->id, 'subject_id' => $physics->id],
        ['group_id' => $business->id, 'subject_id' => $accounting->id],
    ]);

    expect(RoutineEntry::query()->orderBy('id')->pluck('group_id')->all())->toBe([$science->id, $business->id]);

    expect(fn () => $action->handle($routine, $routine->periods[0], WeekDay::Saturday, $nine, null, [
        ['subject_id' => $physics->id],
        ['subject_id' => $accounting->id],
    ]))->toThrow(ValidationException::class);
});

it('refuses a subject in a break, a day off, or a class outside the routine', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six], [['Tiffin', '12:00', '12:30', true], ['1st', '12:30', '13:10']]);
    $action = app(SaveRoutineCellAction::class);
    $row = [['subject_id' => $math->id]];

    expect(fn () => $action->handle($routine, $routine->periods[0], WeekDay::Saturday, $six, null, $row))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($routine, $routine->periods[1], WeekDay::Friday, $six, null, $row))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($routine, $routine->periods[1], WeekDay::Saturday, $seven, null, $row))->toThrow(ValidationException::class);

    expect(RoutineEntry::count())->toBe(0);
});

it('blocks publishing while a teacher clashes', function () {
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40']]);
    routineTestEntry($routine, $routine->periods[0], $six, $karim);
    $clash = routineTestEntry($routine, $routine->periods[0], $seven, $karim);

    expect(fn () => app(PublishRoutineSetAction::class)->handle($routine))->toThrow(ValidationException::class)
        ->and($routine->refresh()->isPublished())->toBeFalse();

    $clash->delete();
    app(PublishRoutineSetAction::class)->handle($routine);

    expect($routine->refresh()->isPublished())->toBeTrue();
});

it('suggests the teacher of the subject from teacher subjects, section teacher first', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $classTeacher = routineTestTeacher('Whole Class');
    $sectionTeacher = routineTestTeacher('Section A');
    $six = routineTestClass('Class 6');
    $sectionA = Section::create(['class_id' => $six->id, 'name' => 'A', 'is_active' => true]);
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);

    TeacherSubject::create(['teacher_id' => $classTeacher->id, 'subject_id' => $math->id, 'class_id' => $six->id, 'section_id' => null, 'session_year' => $this->year]);
    TeacherSubject::create(['teacher_id' => $sectionTeacher->id, 'subject_id' => $math->id, 'class_id' => $six->id, 'section_id' => $sectionA->id, 'session_year' => $this->year]);

    expect(RoutineCellOptions::suggestedTeacherId($routine, $six, $sectionA->id, $math->id))->toBe($sectionTeacher->id)
        ->and(RoutineCellOptions::suggestedTeacherId($routine, $six, null, $math->id))->toBe($classTeacher->id)
        ->and(RoutineCellOptions::teachers($routine, $six, null, $math->id, [$sectionTeacher->id => 'Class 7, 10:00 - 10:40']))->toBe([
            'এই বিষয়ের শিক্ষক' => [$classTeacher->id => 'Whole Class'],
            'অন্যান্য শিক্ষক' => [$sectionTeacher->id => 'Section A - ব্যস্ত: Class 7, 10:00 - 10:40'],
        ]);
});

it('builds a row per active section, or per class without sections', function () {
    $six = routineTestClass('Class 6', order: 1);
    $nine = routineTestClass('Class 9', order: 2);
    $nine->update(['has_section' => true]);
    $b = Section::create(['class_id' => $nine->id, 'name' => 'B', 'is_active' => true]);
    $a = Section::create(['class_id' => $nine->id, 'name' => 'A', 'is_active' => true]);
    Section::create(['class_id' => $nine->id, 'name' => 'C', 'is_active' => false]);
    $routine = routineTestSet([$nine, $six], [['1st', '10:00', '10:40']]);

    expect(collect(RoutineRows::for($routine))->pluck('label')->all())->toBe(['Class 6', 'Class 9 - A', 'Class 9 - B'])
        ->and(collect(RoutineRows::for($routine))->pluck('key')->all())->toBe(["{$six->id}-0", "{$nine->id}-{$a->id}", "{$nine->id}-{$b->id}"]);
});

it('orders working days from Saturday and drops the weekend by default', function () {
    expect(RoutineDays::defaultWorkingDays())->toBe(['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday'])
        ->and(array_map(fn (WeekDay $day): string => $day->value, RoutineDays::ordered(['monday', 'saturday'])))->toBe(['saturday', 'monday']);
});

it('rejects periods that overlap each other', function () {
    expect(RoutineSetForm::overlapMessage([
        ['name' => '1st', 'start_time' => '10:00', 'end_time' => '10:40'],
        ['name' => '2nd', 'start_time' => '10:30', 'end_time' => '11:10'],
    ]))->toContain('1st')
        ->and(RoutineSetForm::overlapMessage(RoutineSetForm::defaultPeriods()))->toBeNull();
});

it('creates a routine with its classes and periods from the admin panel', function () {
    $this->actingAs(routineAdmin());
    $six = routineTestClass('Class 6');

    Livewire::test(CreateRoutineSet::class)
        ->fillForm([
            'name' => 'Secondary Routine',
            'session_year' => $this->year,
            'classes' => [(string) $six->id],
            'working_days' => ['saturday', 'sunday'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $routine = RoutineSet::query()->sole();

    expect($routine->classes->pluck('id')->all())->toBe([$six->id])
        ->and($routine->periods)->toHaveCount(count(RoutineSetForm::defaultPeriods()))
        ->and($routine->working_days)->toBe(['saturday', 'sunday']);
});

it('ticks the classes of a level when a level is chosen', function () {
    $this->actingAs(routineAdmin());
    $one = routineTestClass('Class 1', ClassLevel::Primary);
    routineTestClass('Class 6', ClassLevel::Secondary);

    Livewire::test(CreateRoutineSet::class)
        ->fillForm(['level_shortcut' => ClassLevel::Primary->value])
        ->assertSchemaStateSet(['classes' => [(string) $one->id]]);
});

it('fills a cell from the routine grid with the subject teacher filled in', function () {
    $this->actingAs(routineAdmin());
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    ClassGroupSubject::create(['class_id' => $six->id, 'subject_id' => $math->id, 'group_id' => null, 'subject_type' => SubjectType::Compulsory]);
    TeacherSubject::create(['teacher_id' => $karim->id, 'subject_id' => $math->id, 'class_id' => $six->id, 'section_id' => null, 'session_year' => $this->year]);
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);
    $period = $routine->periods[0];

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->assertOk()
        ->set('day', 'sunday')
        ->mountAction('editCell', ['classId' => $six->id, 'sectionId' => null, 'periodId' => $period->id])
        ->setActionData(['rows' => [['subject_id' => $math->id]]])
        ->assertActionDataSet(fn (array $data): bool => (int) (array_values($data['rows'])[0]['teacher_id'] ?? 0) === $karim->id)
        ->callMountedAction()
        ->assertNotified('Saved');

    assertDatabaseHas(RoutineEntry::class, [
        'routine_set_id' => $routine->id,
        'routine_period_id' => $period->id,
        'day' => 'sunday',
        'class_id' => $six->id,
        'subject_id' => $math->id,
        'teacher_id' => $karim->id,
    ]);
});

it('shows the clashes on the routine grid', function () {
    $this->actingAs(routineAdmin());
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40']]);
    routineTestEntry($routine, $routine->periods[0], $six, $karim);
    routineTestEntry($routine, $routine->periods[0], $seven, $karim);

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->assertSee('2টি ঘরে শিক্ষক বা রুমের সময়-সংঘর্ষ')
        ->assertSee('Karim: Class 6, 10:00 - 10:40 ও Class 7, 10:00 - 10:40');
});

it('lets a viewer open the grid but not change it', function () {
    Permission::firstOrCreate(['name' => RoutinePermission::VIEW_CLASS_ROUTINES->value, 'guard_name' => 'web']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(RoutinePermission::VIEW_CLASS_ROUTINES->value);
    $this->actingAs($viewer);
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);

    expect(RoutineSetResource::canViewAny())->toBeTrue()
        ->and(RoutineSetResource::canCreate())->toBeFalse()
        ->and(RoutineSetResource::canEdit($routine))->toBeFalse();

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->assertOk()
        ->assertActionHidden('publish')
        ->assertActionHidden(TestAction::make('editCell')->arguments(['classId' => $six->id, 'sectionId' => null, 'periodId' => $routine->periods[0]->id]));
});

it('makes chosen teachers routine in-charges and takes it back from the others', function () {
    $this->actingAs(routineAdmin());
    $karim = routineTestTeacher('Karim');
    $rahim = routineTestTeacher('Rahim');

    Livewire::test(ListRoutineSets::class)
        ->callAction('routineIncharges', ['teacher_ids' => [(string) $karim->id, (string) $rahim->id]])
        ->assertNotified();

    expect(User::find($karim->user_id)->can(RoutinePermission::MANAGE_CLASS_ROUTINES->value))->toBeTrue()
        ->and(User::find($rahim->user_id)->can(RoutinePermission::MANAGE_CLASS_ROUTINES->value))->toBeTrue();

    app(SyncRoutineInchargesAction::class)->handle([$karim->id]);

    expect(app(SyncRoutineInchargesAction::class)->current()->pluck('id')->all())->toBe([$karim->id])
        ->and(User::find($rahim->user_id)->can(RoutinePermission::MANAGE_CLASS_ROUTINES->value))->toBeFalse();
});

it('shows the routine in-charges as badges on the list page to those who assign them', function () {
    $this->actingAs(routineAdmin());
    $rahim = routineTestTeacher('Rahim');
    $karim = routineTestTeacher('Karim');

    $page = Livewire::test(ListRoutineSets::class)
        ->assertSeeInOrder(['Routine In-charges:', 'None assigned yet'])
        ->callAction('routineIncharges', ['teacher_ids' => [(string) $rahim->id, (string) $karim->id]])
        ->assertDontSee('None assigned yet');

    $subheading = $page->instance()->getSubheading()->toHtml();

    expect(strip_tags($subheading))->toMatch('/Routine In-charges:\s+Karim\s+Remove Karim\s+Rahim\s+Remove Rahim/')
        ->and(substr_count($subheading, 'fi-badge '))->toBe(2);

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findOrCreate(RoutinePermission::VIEW_CLASS_ROUTINES->value, 'web'));
    $this->actingAs($viewer);

    Livewire::test(ListRoutineSets::class)
        ->assertOk()
        ->assertDontSee('Routine In-charges:');
});

it('removes one routine in-charge with the cross on the badge', function () {
    $this->actingAs(routineAdmin());
    $karim = routineTestTeacher('Karim');
    $rahim = routineTestTeacher('Rahim');
    app(SyncRoutineInchargesAction::class)->handle([$karim->id, $rahim->id]);

    Livewire::test(ListRoutineSets::class)
        ->assertSeeHtml("mountAction('removeRoutineIncharge', { teacherId: {$karim->id} })")
        ->callAction('removeRoutineIncharge', arguments: ['teacherId' => $karim->id])
        ->assertNotified('Routine in-charge removed')
        ->assertDontSeeHtml("mountAction('removeRoutineIncharge', { teacherId: {$karim->id} })");

    expect(app(SyncRoutineInchargesAction::class)->current()->pluck('id')->all())->toBe([$rahim->id])
        ->and(User::find($karim->user_id)->can(RoutinePermission::VIEW_CLASS_ROUTINES->value))->toBeFalse();
});

it('does not let a teacher without the assign permission remove an in-charge', function () {
    $karim = routineTestTeacher('Karim');
    app(SyncRoutineInchargesAction::class)->handle([$karim->id]);
    $this->actingAs(User::find($karim->user_id));

    Livewire::test(ListRoutineSets::class)
        ->assertActionHidden('removeRoutineIncharge');
});

it('shows class routines in the teacher panel only to routine in-charges', function () {
    Filament::setCurrentPanel('teacher');
    $karim = routineTestTeacher('Karim');
    $rahim = routineTestTeacher('Rahim');
    app(SyncRoutineInchargesAction::class)->handle([$karim->id]);

    $this->actingAs(User::find($karim->user_id));
    expect(TeacherRoutineSetResource::canViewAny())->toBeTrue()
        ->and(TeacherRoutineSetResource::canCreate())->toBeTrue();

    $this->actingAs(User::find($rahim->user_id));
    expect(TeacherRoutineSetResource::canViewAny())->toBeFalse();
});

it('downloads the class, teacher and master routine PDFs', function (string $type) {
    $this->actingAs(routineAdmin());
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['Tiffin', '10:40', '11:00', true]]);
    routineTestEntry($routine, $routine->periods[0], $six, $karim, $math);

    $this->get(route('class-routines.pdf', ['routineSet' => $routine->id, 'type' => $type, 'language' => 'bn']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
})->with(['class', 'teacher', 'master']);

it('refuses the routine PDF without the view permission', function () {
    $this->actingAs(User::factory()->create());
    $routine = routineTestSet([routineTestClass('Class 6')], [['1st', '10:00', '10:40']]);

    $this->get(route('class-routines.pdf', ['routineSet' => $routine->id, 'type' => 'class']))->assertForbidden();
});

it('copies a day to other days, filling only empty cells unless asked to replace', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $english = Subject::create(['name' => 'English', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);
    routineTestEntry($routine, $routine->periods[0], $six, null, $math);
    routineTestEntry($routine, $routine->periods[1], $six, null, $math);
    routineTestEntry($routine, $routine->periods[0], $six, null, $english, WeekDay::Sunday);
    $action = app(CopyRoutineDayAction::class);

    expect($action->handle($routine, WeekDay::Saturday, ['sunday', 'monday']))->toBe(3)
        ->and($routine->entries()->where('day', 'sunday')->orderBy('routine_period_id')->pluck('subject_id')->all())->toBe([$english->id, $math->id]);

    expect($action->handle($routine, WeekDay::Saturday, ['sunday'], replaceExisting: true))->toBe(2)
        ->and($routine->entries()->where('day', 'sunday')->pluck('subject_id')->unique()->all())->toBe([$math->id])
        ->and(fn () => $action->handle($routine, WeekDay::Saturday, ['saturday', 'friday']))->toThrow(ValidationException::class);
});

it('swaps two cells of a row and reports a clash it causes', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20'], ['Tiffin', '11:20', '11:40', true]]);
    $entry = routineTestEntry($routine, $routine->periods[0], $six, $karim, $math);
    routineTestEntry($routine, $routine->periods[1], $seven, $karim, $math);

    $clashes = app(SwapRoutineCellsAction::class)->handle($routine, WeekDay::Saturday, $six, null, $routine->periods[0], $routine->periods[1]);

    expect($entry->refresh()->routine_period_id)->toBe($routine->periods[1]->id)
        ->and($clashes->keys()->all())->toBe([$entry->id])
        ->and(fn () => app(SwapRoutineCellsAction::class)->handle($routine, WeekDay::Saturday, $six, null, $routine->periods[0], $routine->periods[2]))
        ->toThrow(ValidationException::class);
});

it('swaps cells by dragging in the grid', function () {
    $this->actingAs(routineAdmin());
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);
    $entry = routineTestEntry($routine, $routine->periods[0], $six, null, $math);

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->call('swapCells', "{$six->id}-0", $routine->periods[0]->id, $routine->periods[1]->id)
        ->assertNotified('Cells swapped');

    expect($entry->refresh()->routine_period_id)->toBe($routine->periods[1]->id);
});

it('copies a routine to a new session as a draft and switches off the old one', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);
    $routine->update(['published_at' => now()]);
    routineTestEntry($routine, $routine->periods[1], $six, null, $math);

    $copy = app(ReplicateRoutineSetAction::class)->handle($routine, 'Routine Next', $this->year + 1);

    expect($copy->session_year)->toBe($this->year + 1)
        ->and($copy->isPublished())->toBeFalse()
        ->and($copy->classes()->pluck('classes.id')->all())->toBe([$six->id])
        ->and($copy->periods()->pluck('name')->all())->toBe(['1st', '2nd'])
        ->and($copy->entries()->sole()->period->name)->toBe('2nd')
        ->and($copy->entries()->sole()->period->routine_set_id)->toBe($copy->id)
        ->and($routine->refresh()->is_active)->toBeFalse();
});

it('copies a routine to a new session from the routine list', function () {
    $this->actingAs(routineAdmin());
    $routine = routineTestSet([routineTestClass('Class 6')], [['1st', '10:00', '10:40']]);

    Livewire::test(ListRoutineSets::class)
        ->callAction(TestAction::make('copyToNewSession')->table($routine), ['name' => 'Copied', 'session_year' => $this->year + 1, 'deactivate_source' => false])
        ->assertNotified('Routine copied');

    expect(RoutineSet::query()->where('name', 'Copied')->sole()->session_year)->toBe($this->year + 1)
        ->and($routine->refresh()->is_active)->toBeTrue();
});

it('counts each subject\'s weekly periods against the class requirement', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $english = Subject::create(['name' => 'English', 'is_active' => true]);
    $science = Subject::create(['name' => 'Science', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);
    app(SaveRoutineSubjectLoadsAction::class)->handle($six, [$math->id => 6, $science->id => 3, $english->id => '']);
    routineTestEntry($routine, $routine->periods[0], $six, null, $math);
    routineTestEntry($routine, $routine->periods[1], $six, null, $math, WeekDay::Sunday);
    routineTestEntry($routine, $routine->periods[1], $six, null, $english);

    expect(RoutineSubjectProgress::for($routine)["{$six->id}-0"])->toEqualCanonicalizing([
        $math->id => ['name' => 'Math', 'placed' => 2, 'required' => 6],
        $science->id => ['name' => 'Science', 'placed' => 0, 'required' => 3],
        $english->id => ['name' => 'English', 'placed' => 1, 'required' => null],
    ]);

    app(SaveRoutineSubjectLoadsAction::class)->handle($six, [$math->id => 0]);

    expect(RoutineSubjectLoad::query()->pluck('subject_id')->all())->toBe([$science->id]);
});

it('saves weekly periods from the routine grid', function () {
    $this->actingAs(routineAdmin());
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    ClassGroupSubject::create(['class_id' => $six->id, 'subject_id' => $math->id, 'group_id' => null, 'subject_type' => SubjectType::Compulsory]);
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->callAction('weeklyPeriods', ['class_id' => $six->id, 'loads' => [$math->id => 5]])
        ->assertNotified('Weekly periods saved')
        ->assertSee('Math 0/5');

    assertDatabaseHas(RoutineSubjectLoad::class, ['class_id' => $six->id, 'subject_id' => $math->id, 'periods_per_week' => 5]);
});

it('shows a row per teacher with free periods in the teacher view', function () {
    $this->actingAs(routineAdmin());
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);
    routineTestEntry($routine, $routine->periods[0], $six, $karim, $math);

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->call('selectViewMode', 'teacher')
        ->assertSet('viewMode', 'teacher')
        ->assertSeeInOrder(['Karim', 'Class 6', 'Math', 'Free']);
});

it('shows a teacher their periods of published routines only, in clock order', function () {
    Filament::setCurrentPanel('teacher');
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $two = routineTestClass('Class 2', ClassLevel::Primary);
    $six = routineTestClass('Class 6');
    $primary = routineTestSet([$two], [['1st', '08:00', '08:40']], ['published_at' => now()]);
    $secondary = routineTestSet([$six], [['1st', '10:00', '10:40']], ['published_at' => now()]);
    $draft = routineTestSet([$six], [['1st', '12:00', '12:40']]);
    routineTestEntry($secondary, $secondary->periods[0], $six, $karim, $math);
    routineTestEntry($primary, $primary->periods[0], $two, $karim, $math);
    routineTestEntry($draft, $draft->periods[0], $six, $karim, $math);

    $week = OwnRoutine::teacherWeek($karim);

    expect($week->keys()->all())->toBe(['saturday'])
        ->and($week['saturday']->map(fn (RoutineEntry $entry): string => $entry->classSectionLabel())->all())->toBe(['Class 2', 'Class 6']);

    $this->actingAs(User::find($karim->user_id));

    Livewire::test(MyRoutine::class)
        ->assertOk()
        ->assertSeeInOrder(['Class 2', 'Class 6']);

    $this->get(route('class-routines.teacher.pdf', ['routineSet' => $secondary->id]))->assertOk();
    $this->get(route('class-routines.teacher.pdf', ['routineSet' => $draft->id]))->assertForbidden();
});

it('shows a student their class routine with only their section and group', function () {
    Filament::setCurrentPanel('student');
    $science = Group::create(['name' => 'Science', 'is_active' => true]);
    $business = Group::create(['name' => 'Business', 'is_active' => true]);
    $physics = Subject::create(['name' => 'Physics', 'is_active' => true]);
    $accounting = Subject::create(['name' => 'Accounting', 'is_active' => true]);
    $bangla = Subject::create(['name' => 'Bangla', 'is_active' => true]);
    $nine = routineTestClass('Class 9');
    $nine->update(['has_section' => true, 'has_group' => true]);
    $a = Section::create(['class_id' => $nine->id, 'name' => 'A', 'is_active' => true]);
    $b = Section::create(['class_id' => $nine->id, 'name' => 'B', 'is_active' => true]);
    $routine = routineTestSet([$nine], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']], ['published_at' => now()]);
    RoutineEntry::create(['routine_set_id' => $routine->id, 'routine_period_id' => $routine->periods[0]->id, 'day' => 'saturday', 'class_id' => $nine->id, 'section_id' => $a->id, 'group_id' => $science->id, 'subject_id' => $physics->id]);
    RoutineEntry::create(['routine_set_id' => $routine->id, 'routine_period_id' => $routine->periods[0]->id, 'day' => 'saturday', 'class_id' => $nine->id, 'section_id' => $a->id, 'group_id' => $business->id, 'subject_id' => $accounting->id]);
    RoutineEntry::create(['routine_set_id' => $routine->id, 'routine_period_id' => $routine->periods[1]->id, 'day' => 'saturday', 'class_id' => $nine->id, 'section_id' => $b->id, 'subject_id' => $bangla->id]);

    $student = createInvoiceTestStudent($nine, 1);
    $user = User::find($student->user_id);
    $student->update(['current_class_id' => $nine->id, 'current_section_id' => $a->id, 'current_group_id' => $science->id]);
    $this->actingAs($user);

    expect(OwnRoutine::studentRoutineSet($student->refresh())->id)->toBe($routine->id)
        ->and(OwnRoutine::studentCells($routine, $student)->flatten()->pluck('subject_id')->all())->toBe([$physics->id]);

    Livewire::test(ClassRoutine::class)
        ->assertOk()
        ->assertSee('Physics')
        ->assertDontSee('Accounting')
        ->assertDontSee('Bangla');

    $this->get(route('class-routines.student.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $routine->update(['published_at' => null]);
    $this->get(route('class-routines.student.pdf'))->assertNotFound();
});

it('opens a routine for editing with its classes and periods', function () {
    $this->actingAs(routineAdmin());
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);

    Livewire::test(EditRoutineSet::class, ['record' => $routine->id])
        ->assertOk()
        ->assertSchemaStateSet(['name' => $routine->name, 'classes' => [$six->id]])
        ->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($routine->refresh()->name)->toBe('Renamed')
        ->and($routine->periods()->count())->toBe(1);
});

it('finds two classes in one room at the same time, but not the groups of one class', function () {
    $six = routineTestClass('Class 6');
    $seven = routineTestClass('Class 7');
    $nine = routineTestClass('Class 9');
    $routine = routineTestSet([$six, $seven, $nine], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']], [
        'class_rooms' => ["{$six->id}-0" => 'Room 101', "{$nine->id}-0" => 'Room 9'],
    ]);
    $sixEntry = routineTestEntry($routine, $routine->periods[0], $six, null);
    $sevenEntry = routineTestEntry($routine, $routine->periods[0], $seven, null);
    $sevenEntry->update(['room' => ' room  101 ']);
    routineTestEntry($routine, $routine->periods[1], $seven, null)->update(['room' => 'Room 101']);
    routineTestEntry($routine, $routine->periods[0], $nine, null);
    routineTestEntry($routine, $routine->periods[0], $nine, null);

    $roomClashes = TeacherRoutineSchedule::for($routine)->roomClashes();

    expect($roomClashes->keys()->sort()->values()->all())->toBe([$sixEntry->id, $sevenEntry->id])
        ->and($sixEntry->refresh()->effectiveRoom())->toBe('Room 101')
        ->and(fn () => app(PublishRoutineSetAction::class)->handle($routine))->toThrow(ValidationException::class);
});

it('saves a cell room and the class rooms from the routine grid', function () {
    $this->actingAs(routineAdmin());
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $six = routineTestClass('Class 6');
    ClassGroupSubject::create(['class_id' => $six->id, 'subject_id' => $math->id, 'group_id' => null, 'subject_type' => SubjectType::Compulsory]);
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40'], ['2nd', '10:40', '11:20']]);
    $cell = ['classId' => $six->id, 'sectionId' => null, 'periodId' => $routine->periods[0]->id];

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->callAction(TestAction::make('editCell')->arguments($cell), ['rows' => [['subject_id' => $math->id, 'teacher_id' => null, 'room' => 'Science Lab']]])
        ->assertNotified('Saved')
        ->callAction('classRooms', ['rooms' => ["{$six->id}-0" => 'Room 6']])
        ->assertNotified('Rooms saved')
        ->assertSee('Science Lab');

    expect($routine->refresh()->class_rooms)->toBe(["{$six->id}-0" => 'Room 6'])
        ->and(RoutineEntry::query()->value('room'))->toBe('Science Lab');
});

it('auto fills empty cells from weekly periods without a teacher clash and clears only its own cells', function () {
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $english = Subject::create(['name' => 'English', 'is_active' => true]);
    $science = Subject::create(['name' => 'Science', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $rahim = routineTestTeacher('Rahim');
    $six = routineTestClass('Class 6', order: 1);
    $seven = routineTestClass('Class 7', order: 2);
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40'], ['Tiffin', '10:40', '11:00', true], ['2nd', '11:00', '11:40']], [
        'working_days' => ['saturday', 'sunday'],
    ]);
    [$first, , $second] = $routine->periods->all();

    foreach ([[$six, $math, $karim], [$seven, $math, $karim], [$six, $english, $rahim]] as [$class, $subject, $teacher]) {
        TeacherSubject::create(['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'class_id' => $class->id, 'section_id' => null, 'session_year' => $this->year]);
    }

    app(SaveRoutineSubjectLoadsAction::class)->handle($six, [$math->id => 2, $english->id => 1, $science->id => 1]);
    app(SaveRoutineSubjectLoadsAction::class)->handle($seven, [$math->id => 2]);
    $manual = routineTestEntry($routine, $first, $six, $rahim, $english);

    $result = app(AutoFillRoutineAction::class)->handle($routine);

    $autoEntries = RoutineEntry::query()->where('is_auto', true)->get();

    expect($result['placed'])->toBe(4)
        ->and($result['problems'])->toHaveCount(1)
        ->and($result['problems'][0])->toContain('Science')
        ->and($autoEntries)->toHaveCount(4)
        ->and($autoEntries->every(fn (RoutineEntry $entry): bool => $entry->teacher_id === $karim->id && $entry->subject_id === $math->id))->toBeTrue()
        ->and($autoEntries->pluck('routine_period_id')->unique()->diff([$first->id, $second->id])->all())->toBe([])
        ->and($autoEntries->where('class_id', $six->id)->pluck('day')->map->value->sort()->values()->all())->toBe(['saturday', 'sunday'])
        ->and(TeacherRoutineSchedule::for($routine)->clashes())->toBeEmpty()
        ->and($manual->refresh()->is_auto)->toBeFalse();

    expect(app(AutoFillRoutineAction::class)->clear($routine))->toBe(4)
        ->and(RoutineEntry::query()->pluck('id')->all())->toBe([$manual->id]);
});

it('auto fills from the routine grid and says what it could not place', function () {
    $this->actingAs(routineAdmin());
    $six = routineTestClass('Class 6');
    $routine = routineTestSet([$six], [['1st', '10:00', '10:40']]);

    Livewire::test(ManageRoutine::class, ['record' => $routine->id])
        ->callAction('autoFill')
        ->assertNotified('0টি পিরিয়ড বসানো হয়েছে');
});

/**
 * A published Saturday routine: Karim teaches Class 6 and Rahim Class 7 in
 * the 1st period, Salam and Babul are free; today is a Saturday.
 *
 * @return array{routine: RoutineSet, entry: RoutineEntry, karim: TeacherProfile, rahim: TeacherProfile, salam: TeacherProfile, babul: TeacherProfile, math: Subject, date: CarbonInterface}
 */
function routineSubstituteSetup(): array
{
    test()->travelTo(now()->next(Carbon::SATURDAY)->setTime(9, 0));
    $math = Subject::create(['name' => 'Math', 'is_active' => true]);
    $karim = routineTestTeacher('Karim');
    $rahim = routineTestTeacher('Rahim');
    $salam = routineTestTeacher('Salam');
    $babul = routineTestTeacher('Babul');
    $six = routineTestClass('Class 6', order: 1);
    $seven = routineTestClass('Class 7', order: 2);
    $routine = routineTestSet([$six, $seven], [['1st', '10:00', '10:40']], ['published_at' => now()]);
    $entry = routineTestEntry($routine, $routine->periods[0], $six, $karim, $math);
    routineTestEntry($routine, $routine->periods[0], $seven, $rahim, $math);
    TeacherSubject::create(['teacher_id' => $salam->id, 'subject_id' => $math->id, 'class_id' => $six->id, 'section_id' => null, 'session_year' => (int) now()->year]);

    return ['routine' => $routine, 'entry' => $entry, 'karim' => $karim, 'rahim' => $rahim, 'salam' => $salam, 'babul' => $babul, 'math' => $math, 'date' => now()];
}

it('offers only free teachers as substitutes, subject teachers first', function () {
    ['entry' => $entry, 'karim' => $karim, 'salam' => $salam, 'babul' => $babul, 'date' => $date] = routineSubstituteSetup();
    LeaveApplication::factory()->approved()->create([
        'applicant_type' => (new TeacherProfile)->getMorphClass(),
        'applicant_id' => $babul->id,
        'from_date' => $date->toDateString(),
        'to_date' => $date->toDateString(),
    ]);

    expect(RoutineSubstitutes::onLeave($date))->toBe([$babul->id])
        ->and(RoutineSubstitutes::periodsOf($karim, $date)->pluck('id')->all())->toBe([$entry->id])
        ->and(RoutineSubstitutes::freeTeachersFor($entry, $date))->toBe([
            'এই বিষয়ের শিক্ষক' => [$salam->id => 'Salam - এই দিনে 0টি পিরিয়ড'],
            'অন্যান্য ফাঁকা শিক্ষক' => [],
        ]);
});

it('assigns a substitute, tells them, and refuses a busy teacher', function () {
    ['entry' => $entry, 'karim' => $karim, 'rahim' => $rahim, 'salam' => $salam, 'date' => $date] = routineSubstituteSetup();
    $admin = routineAdmin();

    app(AssignRoutineSubstituteAction::class)->handle($date, $entry, $salam, 'Karim is sick', $admin);

    assertDatabaseHas(RoutineSubstitution::class, [
        'routine_entry_id' => $entry->id,
        'absent_teacher_id' => $karim->id,
        'substitute_teacher_id' => $salam->id,
        'assigned_by' => $admin->id,
    ]);

    expect($salam->user->notifications()->count())->toBe(1)
        ->and(RoutineSubstitutes::takenBy($salam, $date))->toHaveCount(1)
        ->and(fn () => app(AssignRoutineSubstituteAction::class)->handle($date, $entry, $rahim))->toThrow(ValidationException::class);

    app(AssignRoutineSubstituteAction::class)->remove($date, $entry);

    expect(RoutineSubstitution::query()->count())->toBe(0);
});

it('assigns a substitute from the substitute teachers page and shows it in their routine', function () {
    ['entry' => $entry, 'karim' => $karim, 'salam' => $salam, 'date' => $date] = routineSubstituteSetup();
    $this->actingAs(routineAdmin());

    Livewire::test(RoutineSubstitutesPage::class)
        ->fillForm(['date' => $date->toDateString(), 'teacher_id' => $karim->id])
        ->assertSee('Class 6')
        ->callAction(TestAction::make('assign')->arguments(['entryId' => $entry->id]), ['substitute_teacher_id' => $salam->id])
        ->assertNotified('Substitute assigned')
        ->assertSee('Salam');

    Filament::setCurrentPanel('teacher');
    $this->actingAs(User::find($salam->user_id));

    Livewire::test(MyRoutine::class)
        ->assertSee('আজ আপনার বদলি ক্লাস')
        ->assertSee('Karim-এর বদলে');

    $this->actingAs(User::find($karim->user_id));

    Livewire::test(MyRoutine::class)->assertSee('বদলি: Salam');
});

it('lets a viewer see substitutes but not assign them', function () {
    ['entry' => $entry, 'karim' => $karim, 'date' => $date] = routineSubstituteSetup();
    Permission::firstOrCreate(['name' => RoutinePermission::VIEW_CLASS_ROUTINES->value, 'guard_name' => 'web']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(RoutinePermission::VIEW_CLASS_ROUTINES->value);
    $this->actingAs($viewer);

    Livewire::test(RoutineSubstitutesPage::class)
        ->fillForm(['date' => $date->toDateString(), 'teacher_id' => $karim->id])
        ->assertActionHidden(TestAction::make('assign')->arguments(['entryId' => $entry->id]));

    $this->actingAs(User::factory()->create());
    $this->get(RoutineSetResource::getUrl('substitutes'))->assertForbidden();
});
