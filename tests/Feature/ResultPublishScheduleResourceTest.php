<?php

use App\Enums\UserType;
use App\Filament\Resources\ResultPublishSchedules\Pages\CreateResultPublishSchedule;
use App\Filament\Resources\ResultPublishSchedules\Pages\EditResultPublishSchedule;
use App\Filament\Resources\ResultPublishSchedules\Pages\ListResultPublishSchedules;
use App\Models\ExamType;
use App\Models\ResultPublishSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]));
    $this->actingAs($this->admin);
    $this->examType = ExamType::create(['name' => 'Annual', 'is_active' => true]);
});

it('sets a common result publish time for an exam type and session', function (): void {
    $publishAt = now()->addDays(2)->setTime(10, 0);

    Livewire::test(CreateResultPublishSchedule::class)
        ->fillForm([
            'exam_type_id' => $this->examType->id,
            'session_year' => now()->year,
            'publish_at' => $publishAt->format('Y-m-d H:i:s'),
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    assertDatabaseHas(ResultPublishSchedule::class, [
        'exam_type_id' => $this->examType->id,
        'session_year' => now()->year,
        'publish_at' => $publishAt->toDateTimeString(),
        'created_by' => $this->admin->id,
    ]);
});

it('rejects a past time and a second schedule for the same exam type and session', function (): void {
    ResultPublishSchedule::factory()->create(['exam_type_id' => $this->examType->id, 'session_year' => now()->year]);

    Livewire::test(CreateResultPublishSchedule::class)
        ->fillForm([
            'exam_type_id' => $this->examType->id,
            'session_year' => now()->year,
            'publish_at' => now()->subHour()->format('Y-m-d H:i:s'),
        ])
        ->call('create')
        ->assertHasFormErrors(['exam_type_id' => 'unique', 'publish_at' => 'after']);
});

it('changes the common time', function (): void {
    $schedule = ResultPublishSchedule::factory()->create(['exam_type_id' => $this->examType->id, 'session_year' => now()->year]);
    $publishAt = now()->addDays(3)->setTime(9, 30);

    Livewire::test(EditResultPublishSchedule::class, ['record' => $schedule->id])
        ->fillForm(['publish_at' => $publishAt->format('Y-m-d H:i:s')])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($schedule->fresh()->publish_at->eq($publishAt))->toBeTrue();
});

it('lists the schedules', function (): void {
    $schedule = ResultPublishSchedule::factory()->create(['exam_type_id' => $this->examType->id, 'session_year' => now()->year]);

    Livewire::test(ListResultPublishSchedules::class)
        ->assertCanSeeTableRecords([$schedule])
        ->assertSee('Annual');
});

it('is hidden from a user without academic permissions', function (): void {
    $this->actingAs(User::factory()->create(['user_type' => UserType::Teacher, 'is_active' => true]));

    $this->get(route('filament.admin.resources.result-publish-schedules.index'))->assertForbidden();
});
