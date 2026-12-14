<?php

use App\Enums\ResultRounding;
use App\Enums\UserType;
use App\Filament\Resources\ResultRules\Pages\CreateResultRule;
use App\Filament\Resources\ResultRules\Pages\EditResultRule;
use App\Filament\Resources\ResultRules\Pages\ListResultRules;
use App\Models\Classes;
use App\Models\ExamType;
use App\Models\ResultRule;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->undoRepeaterFake = Repeater::fake();

    $this->classSix = Classes::create(['name' => 'Class 6', 'order' => 6, 'is_active' => true]);
    $this->classSeven = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true]);
    $this->firstSemester = ExamType::create(['name' => '1st Semester', 'is_active' => true]);
    $this->secondSemester = ExamType::create(['name' => '2nd Semester', 'is_active' => true]);
    $this->final = ExamType::create(['name' => 'Final', 'is_active' => true]);
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

/**
 * @return array<string, mixed>
 */
function semesterRuleFormData(object $test, array $overrides = []): array
{
    return [
        'name' => 'Semester system',
        'classes' => [$test->classSix->id, $test->classSeven->id],
        'target_exam_type_id' => $test->final->id,
        'full_marks' => null,
        'rounding' => ResultRounding::Nearest->value,
        'components' => [
            ['exam_type_id' => $test->firstSemester->id, 'weight_percent' => 25, 'must_pass' => true],
            ['exam_type_id' => $test->secondSemester->id, 'weight_percent' => 25, 'must_pass' => false],
            ['exam_type_id' => $test->final->id, 'weight_percent' => 50, 'must_pass' => true],
        ],
        ...$overrides,
    ];
}

it('creates a result rule with its classes and components, and logs it once', function () {
    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this))
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = ResultRule::with('classes', 'components')->sole();

    expect($rule->target_exam_type_id)->toBe($this->final->id)
        ->and($rule->rounding)->toBe(ResultRounding::Nearest)
        ->and($rule->classes->pluck('name')->sort()->values()->all())->toBe(['Class 6', 'Class 7'])
        ->and($rule->components->map(fn ($component) => [$component->exam_type_id, $component->weight_percent, $component->must_pass])->all())->toBe([
            [$this->firstSemester->id, 25.0, true],
            [$this->secondSemester->id, 25.0, false],
            [$this->final->id, 50.0, true],
        ])
        ->and($rule->componentsSummary())->toBe('1st Semester 25% + 2nd Semester 25% + Final 50%');

    $activity = Activity::where('log_name', 'result_rule')->sole();

    expect($activity->event)->toBe('created')
        ->and($activity->properties->get('attributes')['class_id_label'])->toBe(['Class 6', 'Class 7']);
});

it('refuses components that do not add up to 100%', function () {
    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this, ['components' => [
            ['exam_type_id' => $this->firstSemester->id, 'weight_percent' => 25, 'must_pass' => false],
            ['exam_type_id' => $this->final->id, 'weight_percent' => 50, 'must_pass' => false],
        ]]))
        ->call('create')
        ->assertHasFormErrors(['components']);

    expect(ResultRule::count())->toBe(0);
});

it('refuses a rule whose own exam is not one of its components', function () {
    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this, ['components' => [
            ['exam_type_id' => $this->firstSemester->id, 'weight_percent' => 50, 'must_pass' => false],
            ['exam_type_id' => $this->secondSemester->id, 'weight_percent' => 50, 'must_pass' => false],
        ]]))
        ->call('create')
        ->assertHasFormErrors(['components']);
});

it('refuses a class that another rule already covers', function () {
    makeResultRule($this->classSix, $this->final, [[$this->final, 100]]);

    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this))
        ->call('create')
        ->assertHasFormErrors(['classes']);
});

it('lets a rule keep its own classes when it is edited, and logs old and new', function () {
    $rule = makeResultRule($this->classSix, $this->final, [[$this->firstSemester, 25], [$this->secondSemester, 25], [$this->final, 50]]);

    Livewire::test(EditResultRule::class, ['record' => $rule->id])
        ->fillForm(semesterRuleFormData($this, [
            'classes' => [$this->classSix->id],
            'components' => [
                ['exam_type_id' => $this->firstSemester->id, 'weight_percent' => 20, 'must_pass' => false],
                ['exam_type_id' => $this->secondSemester->id, 'weight_percent' => 30, 'must_pass' => false],
                ['exam_type_id' => $this->final->id, 'weight_percent' => 50, 'must_pass' => false],
            ],
        ]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($rule->refresh()->componentsSummary())->toBe('1st Semester 20% + 2nd Semester 30% + Final 50%');

    $activity = Activity::where('log_name', 'result_rule')->where('event', 'updated')->sole();

    expect($activity->properties->get('old')['components'])->toBe(['1st Semester 25%', '2nd Semester 25%', 'Final 50%'])
        ->and($activity->properties->get('attributes')['components'])->toBe(['1st Semester 20%', '2nd Semester 30%', 'Final 50%']);
});

it('lists the rules with how each result is made', function () {
    $rule = makeResultRule($this->classSix, $this->final, [[$this->firstSemester, 25], [$this->secondSemester, 25], [$this->final, 50]]);

    Livewire::test(ListResultRules::class)
        ->assertCanSeeTableRecords([$rule])
        ->assertSee('1st Semester 25% + 2nd Semester 25% + Final 50%');
});

it('lets a class have a rule for each exam, but only one for the same exam', function () {
    $halfYearly = ExamType::create(['name' => 'Half Yearly', 'is_active' => true]);
    makeResultRule($this->classSix, $this->final, [[$this->final, 100]]);

    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this, [
            'classes' => [$this->classSix->id],
            'target_exam_type_id' => $halfYearly->id,
            'components' => [
                ['exam_type_id' => $this->firstSemester->id, 'weight_percent' => 25],
                ['exam_type_id' => $halfYearly->id, 'weight_percent' => 75],
            ],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(ResultRule::forClass($this->classSix->id)->count())->toBe(2);
});

it('saves an attendance part with its steps and Late / Leave choices, and nothing of an exam', function () {
    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this, [
            'round_each_component' => true,
            'show_on_tabulation_sheet' => true,
            'components' => [
                ['source' => 'exam', 'exam_type_id' => $this->firstSemester->id, 'weight_percent' => 15, 'count_method' => 'best_n', 'best_n_count' => 2],
                ['source' => 'exam', 'exam_type_id' => $this->final->id, 'weight_percent' => 75, 'must_pass' => true],
                [
                    'source' => 'attendance',
                    'weight_percent' => 10,
                    'must_pass' => true,
                    'pass_marks' => 4,
                    'attendance_method' => 'slab',
                    'attendance_slabs' => [['min_percent' => 90, 'marks' => 10], ['min_percent' => 80, 'marks' => 8]],
                    'count_late_as_present' => true,
                    'count_leave_as_present' => true,
                ],
            ],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = ResultRule::with('components')->sole();
    $attendance = $rule->components->last();

    expect($rule->round_each_component)->toBeTrue()
        ->and($rule->show_on_tabulation_sheet)->toBeTrue()
        ->and($rule->componentsSummary())->toBe('1st Semester 15% + Final 75% + Attendance 10%')
        ->and($rule->components->first()->count_method?->value)->toBe('best_n')
        ->and($rule->components->first()->best_n_count)->toBe(2)
        ->and($attendance->isAttendance())->toBeTrue()
        ->and($attendance->exam_type_id)->toBeNull()
        ->and($attendance->attendance_method?->value)->toBe('slab')
        ->and($attendance->attendance_slabs)->toBe([['min_percent' => 90, 'marks' => 10], ['min_percent' => 80, 'marks' => 8]])
        ->and($attendance->count_leave_as_present)->toBeTrue()
        ->and($attendance->pass_marks)->toBe(4.0);
});

it('refuses a second attendance part', function () {
    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this, ['components' => [
            ['source' => 'exam', 'exam_type_id' => $this->final->id, 'weight_percent' => 80],
            ['source' => 'attendance', 'weight_percent' => 10, 'attendance_method' => 'proportional'],
            ['source' => 'attendance', 'weight_percent' => 10, 'attendance_method' => 'proportional'],
        ]]))
        ->call('create')
        ->assertHasFormErrors(['components']);
});

it('saves an attendance part whose marks are written by hand, without any days-to-marks settings', function () {
    Livewire::test(CreateResultRule::class)
        ->fillForm(semesterRuleFormData($this, [
            'components' => [
                ['source' => 'exam', 'exam_type_id' => $this->final->id, 'weight_percent' => 90, 'must_pass' => true],
                [
                    'source' => 'attendance',
                    'weight_percent' => 10,
                    'must_pass' => true,
                    'pass_marks' => 3,
                    'attendance_input' => 'manual_per_subject',
                    'attendance_method' => 'slab',
                    'attendance_slabs' => [['min_percent' => 90, 'marks' => 10]],
                    'count_leave_as_present' => true,
                ],
            ],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $attendance = ResultRule::with('components')->sole()->components->last();

    expect($attendance->attendance_input?->value)->toBe('manual_per_subject')
        ->and($attendance->attendance_method?->value)->toBe('proportional')
        ->and($attendance->attendance_slabs)->toBeNull()
        ->and($attendance->count_leave_as_present)->toBeFalse()
        ->and($attendance->pass_marks)->toBe(3.0)
        ->and(ResultRule::sole()->snapshot()['components'][1]['attendance_input'])->toBe('manual_per_subject');
});

it('shows the text under the rule\'s fields in Bangla, whatever the admin\'s language', function () {
    app()->setLocale('en');

    Livewire::test(CreateResultRule::class)
        ->assertSee(__('A class can have one rule for each exam - e.g. one for Half Yearly and another for Yearly.', [], 'bn'))
        ->assertDontSee('A class can have one rule for each exam - e.g. one for Half Yearly and another for Yearly.')
        ->assertSee('Rule Name')
        ->fillForm(semesterRuleFormData($this, ['components' => [
            ['source' => 'exam', 'exam_type_id' => $this->final->id, 'weight_percent' => 60],
        ]]))
        ->call('create')
        ->assertHasFormErrors(['components' => [__('All parts together must make 100% - now :total%.', ['total' => 60], 'bn')]]);

    expect(app()->getLocale())->toBe('en');
});
