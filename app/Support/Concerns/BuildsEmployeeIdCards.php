<?php

namespace App\Support\Concerns;

use App\Enums\StudentIdCardTemplate;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Support\IdCardPhotoRenderer;
use App\Support\StaffIdCardLayout;
use App\Support\TeacherIdCardLayout;
use Illuminate\Support\Collection;

/**
 * The ID card PDF shared by teachers and staff: same card sheet, with the
 * person's own profile photo as the portrait, cropped where it was placed -
 * so a new profile photo shows up the next time the card is printed.
 */
trait BuildsEmployeeIdCards
{
    use BuildsMpdfDocuments;
    use LaysOutIdCardSheets;

    public function __construct(private IdCardPhotoRenderer $photoRenderer) {}

    /**
     * The active people to print, by name: only the picked ones when
     * $selectedIds is given, otherwise everyone.
     *
     * @param  class-string<TeacherProfile|StaffProfile>  $model
     * @param  array<int, int>|null  $selectedIds
     * @return Collection<int, TeacherProfile|StaffProfile>
     */
    protected function activeEmployees(string $model, ?array $selectedIds): Collection
    {
        return $model::with(['user', 'addresses'])
            ->active()
            ->when($selectedIds !== null, fn ($query) => $query->whereKey($selectedIds))
            ->orderedByUserName()
            ->get();
    }

    /**
     * @param  Collection<int, TeacherProfile|StaffProfile>  $employees
     * @param  class-string<TeacherIdCardLayout|StaffIdCardLayout>  $layout
     */
    protected function buildEmployeeCardsPdf(Collection $employees, string $layout, ?StudentIdCardTemplate $template, string $role): string
    {
        $template ??= $layout::template();

        $mpdf = $this->makeMpdf('A4', 'L');

        $sharedViewData = [
            'school' => $this->schoolBranding($layout::logoColour()),
            'theme' => $template->theme(),
            'frontBackground' => $template->backgroundDataUri('front', self::CARD_WIDTH, self::CARD_HEIGHT),
            'backBackground' => $template->backgroundDataUri('back', self::CARD_WIDTH, self::CARD_HEIGHT),
            'cardWidth' => self::CARD_WIDTH,
            'cardHeight' => self::CARD_HEIGHT,
            'frontFields' => $layout::frontFields(),
            'backFields' => $layout::backFields(),
            'issueDate' => $layout::issueDate(),
            'showQrCode' => $layout::showsQrCode(),
            'role' => $role,
        ];

        // Every card embeds a base64 portrait, so mpdf is fed one page of cards
        // per WriteHTML() call to keep each call's HTML small.
        foreach ($employees->chunk(self::CARDS_PER_PAGE) as $pageIndex => $pageEmployees) {
            if ($pageIndex > 0) {
                $mpdf->AddPage();
            }

            $cards = $pageEmployees->values()->map(fn (TeacherProfile|StaffProfile $profile, int $slot): array => [
                'person' => $profile,
                'photo' => $this->photoRenderer->render(
                    $profile->user?->avatar,
                    ringColour: $template->photoRing(),
                    position: $profile->idCardPhotoPosition(),
                ),
                ...$this->slotOrigin($slot),
            ]);

            $mpdf->WriteHTML(view('documents.employee-id-card-sheet', [...$sharedViewData, 'cards' => $cards])->render());
        }

        return $this->outputMpdfString($mpdf);
    }
}
