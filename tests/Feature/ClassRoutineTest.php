<?php

use App\Actions\Routine\PublishRoutineSetAction;
use App\Actions\Routine\SaveRoutineCellAction;
use App\Actions\Routine\SyncRoutineInchargesAction;
use App\Enums\ClassLevel;
use App\Enums\Permissions\RoutinePermission;
use App\Enums\SubjectType;
use App\Enums\WeekDay;
use App\Filament\Resources\RoutineSets\Pages\CreateRoutineSet;
use App\Filament\Resources\RoutineSets\Pages\ListRoutineSets;
use App\Filament\Resources\RoutineSets\Pages\ManageRoutine;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Filament\Resources\RoutineSets\Schemas\RoutineSetForm;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource as TeacherRoutineSetResource;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Permission;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\Section;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Support\Routine\RoutineCellOptions;
use App\Support\Routine\RoutineDays;
use App\Support\Routine\RoutineRows;
use App\Support\Routine\TeacherRoutineSchedule;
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
        ->assertSee('2টি ঘরে শিক্ষকের সময়-সংঘর্ষ')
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
