<?php

use App\Enums\UserType;
use App\Filament\Pages\MarkStudentAttendance;
use App\Filament\Pages\StaffAttendance;
use App\Filament\Pages\StaffAttendanceHistory;
use App\Filament\Pages\StudentAttendanceDetail;
use App\Filament\Pages\StudentAttendanceHistory;
use App\Filament\Pages\TeacherAttendance;
use App\Filament\Pages\TeacherAttendanceDetail;
use App\Filament\Pages\TeacherAttendanceHistory;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\Exams\Pages\CreateExam;
use App\Models\User;
use App\Support\DateInput;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TimePicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Finder\Finder;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-31 10:00:00');
    Filament::setCurrentPanel('admin');
    test()->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

it('shows every picker as day / month / year without the browser date input', function () {
    expect(DatePicker::make('day'))
        ->isNative()->toBeFalse()
        ->getDisplayFormat()->toBe('d/m/Y')
        ->getFormat()->toBe('Y-m-d')
        ->and(DateTimePicker::make('at')->seconds(false))
        ->isNative()->toBeFalse()
        ->getDisplayFormat()->toBe('d/m/Y H:i')
        ->and(TimePicker::make('time')->isNative())->toBeTrue();
});

it('leaves no browser date input and no other display format in the project', function () {
    $offenders = collect(Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php'))
        ->filter(fn ($file): bool => preg_match('/type="(date|datetime-local)"|->displayFormat\(/', $file->getContents()) === 1)
        ->map(fn ($file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('writes the pattern beside the label of a form date', function () {
    Livewire::test(CreateExam::class)
        ->assertSeeInOrder(['Start Date', DateInput::PATTERN_LABEL, 'End Date', DateInput::PATTERN_LABEL])
        ->assertSeeHtml('DD/MM/YYYY');
});

it('writes the pattern on the attendance pages', function (string $page, int $times) {
    $html = Livewire::test($page)->assertOk()->html();

    expect(substr_count($html, DateInput::PATTERN_LABEL))->toBe($times)
        ->and($html)->toContain('DD/MM/YYYY');
})->with([
    [MarkStudentAttendance::class, 1],
    [TeacherAttendance::class, 1],
    [StaffAttendance::class, 1],
    [StudentAttendanceHistory::class, 2],
    [StudentAttendanceDetail::class, 2],
    [TeacherAttendanceHistory::class, 2],
    [TeacherAttendanceDetail::class, 2],
    [StaffAttendanceHistory::class, 2],
]);

it('keeps the page dates as plain dates whatever the calendar sends', function () {
    Livewire::test(StaffAttendance::class)
        ->set('date', '2026-12-05 00:00:00')
        ->assertSet('date', '2026-12-05')
        ->set('date', null)
        ->assertSet('date', '2026-12-31');

    Livewire::test(StaffAttendanceHistory::class)
        ->set('fromDate', '2026-12-01 00:00:00')
        ->assertSet('fromDate', '2026-12-01')
        ->set('toDate', null)
        ->assertSet('toDate', '');
});

it('includes the first day itself when a log is filtered from a date', function () {
    $activity = activity()->log('First day');
    Activity::query()->whereKey($activity->id)->update(['created_at' => '2026-12-05 09:00:00']);

    Livewire::test(ListActivityLogs::class)
        ->filterTable('created_at', ['from' => '2026-12-05 00:00:00', 'until' => '2026-12-05 00:00:00'])
        ->assertCanSeeTableRecords([$activity->fresh()]);
});
