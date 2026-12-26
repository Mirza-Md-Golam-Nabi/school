<?php

namespace App\Filament\Concerns;

use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The searchable list with checkboxes shared by the teacher and staff ID card pages.
 */
trait SelectsEmployeeIdCards
{
    use SelectsIdCards;

    public string $employeeSearch = '';

    /**
     * Every active person this page prints cards for.
     *
     * @return Collection<int, TeacherProfile|StaffProfile>
     */
    abstract public function employees(): Collection;

    /**
     * Pick everyone the search currently shows, keeping those already picked.
     */
    public function selectShownEmployees(): void
    {
        $shownIds = $this->shownEmployees($this->employees())->modelKeys();

        $this->replaceIdCardSelection($shownIds, $shownIds);
    }

    /**
     * The people whose name, designation or ID number matches the search.
     *
     * @param  Collection<int, TeacherProfile|StaffProfile>  $employees
     * @return Collection<int, TeacherProfile|StaffProfile>
     */
    protected function shownEmployees(Collection $employees): Collection
    {
        $search = trim($this->employeeSearch);

        if ($search === '') {
            return $employees;
        }

        return $employees->filter(fn (TeacherProfile|StaffProfile $employee): bool => Str::contains(
            implode(' ', [$employee->user?->name, $employee->designation, $employee->idCardNumber()]),
            $search,
            ignoreCase: true,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    protected function employeeListViewData(string $viewRoute, string $downloadRoute): array
    {
        $employees = $this->employees();

        return [
            'employees' => $employees,
            'shownEmployees' => $this->shownEmployees($employees),
            ...$this->idCardSelectionViewData($viewRoute, $downloadRoute),
        ];
    }
}
