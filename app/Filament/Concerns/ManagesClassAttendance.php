<?php

namespace App\Filament\Concerns;

use App\Actions\Attendance\SaveClassAttendanceAction;
use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\StudentProfile;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

trait ManagesClassAttendance
{
    use PicksPageDates;

    #[Url(as: 'classId')]
    public int $classId = 0;

    #[Url(as: 'date')]
    public ?string $date = '';

    /** @var array<string> */
    public array $presentIds = [];

    /** @var array<string, Collection> */
    private array $studentsCache = [];

    public function mount(): void
    {
        if (blank($this->date)) {
            $this->date = now()->toDateString();
        }

        $this->loadExistingAttendance();
    }

    public function updatedDate(): void
    {
        $this->loadExistingAttendance();
    }

    public function selectAll(): void
    {
        $this->presentIds = $this->getStudents()
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->toArray();
    }

    public function deselectAll(): void
    {
        $this->presentIds = [];
    }

    public function save(): void
    {
        $students = $this->getStudents();

        $count = app(SaveClassAttendanceAction::class)->handle(
            $this->classId,
            $this->resolveClass(),
            $this->date,
            $students,
            $this->presentIds,
            auth()->id(),
            auth()->user()?->name ?? 'Unknown',
        );

        Notification::make()
            ->success()
            ->title('Attendance saved')
            ->body('Saved for '.$count.' students - '.$this->date)
            ->send();
    }

    /**
     * Students of the class for the selected date. The page asks for the list
     * several times per request (mount, blade, yesterday's attendance), so it
     * is loaded once per class + date.
     */
    public function getStudents(): Collection
    {
        return $this->studentsCache["{$this->classId}|{$this->date}"] ??= $this->loadStudents();
    }

    private function loadStudents(): Collection
    {
        $idsWithAttendance = Attendance::where('attendable_type', StudentProfile::class)
            ->where('date', $this->date)
            ->where('class_id', $this->classId)
            ->pluck('attendable_id');

        return StudentProfile::with('user')
            ->withTrashed()
            ->where('current_class_id', $this->classId)
            ->where(function ($q) use ($idsWithAttendance) {
                $q->where(fn ($q2) => $q2->where('status', StudentStatus::Active)->whereNull('deleted_at'))
                    ->orWhereIn('id', $idsWithAttendance);
            })
            ->orderBy('roll_no')
            ->get();
    }

    public function getYesterdayAttendance(): Collection
    {
        return $this->studentAttendanceOn(Carbon::parse($this->date)->subDay()->toDateString())
            ->pluck('status', 'attendable_id');
    }

    /**
     * Arrival times ("h:i A") of the students a device recorded as late on the
     * selected date, shown next to their names.
     *
     * @return Collection<int, string>
     */
    public function getLateArrivalTimes(): Collection
    {
        return $this->studentAttendanceOn($this->date)
            ->where('status', AttendanceStatus::Late)
            ->pluck('entry_time', 'attendable_id')
            ->map(fn (?string $time): string => $time ? Carbon::parse($time)->format('h:i A') : '');
    }

    /** @return Builder<Attendance> */
    private function studentAttendanceOn(string $date): Builder
    {
        return Attendance::query()
            ->where('attendable_type', StudentProfile::class)
            ->whereIn('attendable_id', $this->getStudents()->pluck('id'))
            ->where('date', $date)
            ->where('class_id', $this->classId)
            ->whereNull('subject_id');
    }

    private function loadExistingAttendance(): void
    {
        $this->presentIds = $this->studentAttendanceOn($this->date)
            ->arrived()
            ->pluck('attendable_id')
            ->map(fn ($id) => (string) $id)
            ->toArray();
    }

    private function resolveClass(): ?Classes
    {
        return $this->classId ? Classes::find($this->classId) : null;
    }
}
