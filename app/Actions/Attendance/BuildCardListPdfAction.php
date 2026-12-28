<?php

namespace App\Actions\Attendance;

use App\Enums\CardListFilter;
use App\Enums\CardListOrder;
use App\Models\AttendanceDevice;
use App\Models\StudentProfile;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class BuildCardListPdfAction
{
    use BuildsMpdfDocuments;

    public function __construct(private BuildCardRosterAction $buildRoster) {}

    /**
     * A printable list to check cards against: each class, the teachers and the
     * staff start on their own page.
     *
     * @param  array<int, string>  $audiences  Keys of BuildCardRosterAction::audienceOptions().
     * @return string|null PDF contents, or null when nobody matches
     */
    public function handle(array $audiences, CardListFilter $filter, CardListOrder $order = CardListOrder::SectionWise, ?AttendanceDevice $device = null): ?string
    {
        $groups = $this->buildRoster->handle($audiences, $filter, $order, $device);

        if ($groups === []) {
            return null;
        }

        $mpdf = $this->makeMpdf('A4', 'P');

        $mpdf->WriteHTML(view('documents.card-list', [
            'deviceName' => $device?->name,
            'groups' => array_map(fn (array $group): array => $this->table($group), $groups),
        ])->render());

        return $this->outputMpdfString($mpdf);
    }

    /**
     * The Group column is there only for a class that has groups.
     *
     * @param  array{title: string, is_student: bool, people: Collection<int, Model>}  $group
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    private function table(array $group): array
    {
        $hasGroups = $group['is_student'] && $group['people']->contains(fn (StudentProfile $student): bool => $student->group !== null);

        return [
            'title' => $group['title'],
            'headers' => [
                ...($group['is_student'] ? ['Roll', 'Name', 'Section', ...($hasGroups ? ['Group'] : [])] : ['Name', 'Designation']),
                'Enroll ID',
                'Card Number',
            ],
            'rows' => $group['people']->map(fn (Model $person): array => $this->row($person, $hasGroups))->all(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function row(Model $person, bool $withGroup): array
    {
        $details = $person instanceof StudentProfile
            ? [sprintf('%02d', $person->roll_no), $person->user?->name, $person->section?->name, ...($withGroup ? [$person->group?->name] : [])]
            : [$person->user?->name, $person->designation];

        return array_map(fn (?string $value): string => filled($value) ? $value : '-', [
            ...$details,
            $person->deviceEnrollments->pluck('enroll_id')->unique()->implode(', '),
            $person->cardNumber(),
        ]);
    }
}
