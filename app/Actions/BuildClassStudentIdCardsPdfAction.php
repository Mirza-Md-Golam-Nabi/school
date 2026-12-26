<?php

namespace App\Actions;

use App\Enums\StudentIdCardTemplate;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Support\Concerns\BuildsMpdfDocuments;
use App\Support\Concerns\LaysOutIdCardSheets;
use App\Support\IdCardPhotoRenderer;
use App\Support\StudentIdCardLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Mpdf\Mpdf;

class BuildClassStudentIdCardsPdfAction
{
    use BuildsMpdfDocuments;
    use LaysOutIdCardSheets;

    public function __construct(private IdCardPhotoRenderer $photoRenderer) {}

    /**
     * Build an ID card PDF for every active student in this class. Each
     * student's front and back sit side by side - so the pair can be cut out
     * as one piece and folded down the middle - four students per landscape A4 page.
     * The cards use the design the school picked unless one is passed in.
     */
    public function handle(Classes $class, ?StudentIdCardTemplate $template = null): string
    {
        $students = $this->studentsOfClass($class);

        abort_if($students->isEmpty(), 404, 'এই ক্লাসে এখনো কোনো active student নেই।');

        return $this->buildPdf($students, $template);
    }

    /**
     * Build one PDF for the active students among the given ones, of any
     * class - in the school's class order, then by roll, with no page breaks
     * between classes so no paper is wasted.
     *
     * @param  array<int, int>  $studentIds
     */
    public function handleSelected(array $studentIds, ?StudentIdCardTemplate $template = null): string
    {
        $students = $this->activeStudents()
            ->whereKey($studentIds)
            ->get()
            ->sortBy([['class.order', 'asc'], ['current_class_id', 'asc'], ['roll_no', 'asc']])
            ->values();

        abort_if($students->isEmpty(), 404, 'বেছে নেওয়া student-দের কেউ এখন active নেই।');

        return $this->buildPdf($students, $template);
    }

    /**
     * @param  Collection<int, StudentProfile>  $students
     */
    private function buildPdf(Collection $students, ?StudentIdCardTemplate $template): string
    {
        $template ??= StudentIdCardLayout::template();

        $mpdf = $this->makeMpdf('A4', 'L');

        $this->writeCards($mpdf, $students, $template, $this->sharedViewData($template));

        return $this->outputMpdfString($mpdf);
    }

    /**
     * Build one PDF holding every active class's ID cards, class by class in
     * the school's class order, each class starting on a fresh page. The pdf
     * is null when no active class has an active student.
     *
     * @return array{pdf: ?string, card_count: int}
     */
    public function buildAllClasses(?StudentIdCardTemplate $template = null): array
    {
        $template ??= StudentIdCardLayout::template();
        $sharedViewData = $this->sharedViewData($template);

        $mpdf = null;
        $cardCount = 0;

        foreach (Classes::query()->active()->orderBy('order')->get() as $class) {
            $students = $this->studentsOfClass($class);

            if ($students->isEmpty()) {
                continue;
            }

            if ($mpdf === null) {
                $mpdf = $this->makeMpdf('A4', 'L');
            } else {
                $mpdf->AddPage();
            }

            $this->writeCards($mpdf, $students, $template, $sharedViewData);

            $cardCount += $students->count();
        }

        return [
            'pdf' => $mpdf === null ? null : $this->outputMpdfString($mpdf),
            'card_count' => $cardCount,
        ];
    }

    /**
     * How many cards the all-classes PDF would hold right now - every active
     * student of an active class.
     */
    public function allClassesCardCount(): int
    {
        return StudentProfile::query()
            ->active()
            ->whereIn('current_class_id', Classes::query()->active()->select('id'))
            ->count();
    }

    /**
     * @return Collection<int, StudentProfile>
     */
    private function studentsOfClass(Classes $class): Collection
    {
        return $this->activeStudents()
            ->where('current_class_id', $class->id)
            ->orderBy('roll_no')
            ->get();
    }

    /**
     * Active students with everything their card prints.
     *
     * @return Builder<StudentProfile>
     */
    private function activeStudents(): Builder
    {
        return StudentProfile::with(['user', 'class.classGroupSubjects.subject.parent', 'group', 'section', 'addresses', 'optionalSubjects.subject.parent'])
            ->active();
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedViewData(StudentIdCardTemplate $template): array
    {
        return [
            'school' => $this->schoolBranding(StudentIdCardLayout::logoColour()),
            'theme' => $template->theme(),
            'frontBackground' => $template->backgroundDataUri('front', self::CARD_WIDTH, self::CARD_HEIGHT),
            'backBackground' => $template->backgroundDataUri('back', self::CARD_WIDTH, self::CARD_HEIGHT),
            'cardWidth' => self::CARD_WIDTH,
            'cardHeight' => self::CARD_HEIGHT,
            'frontFields' => StudentIdCardLayout::frontFields(),
            'backFields' => StudentIdCardLayout::backFields(),
            'validity' => StudentIdCardLayout::validity(),
            'issueDate' => StudentIdCardLayout::issueDate(),
            'showQrCode' => StudentIdCardLayout::showsQrCode(),
        ];
    }

    /**
     * Write the students' cards onto the PDF, starting on its current page.
     *
     * @param  Collection<int, StudentProfile>  $students
     * @param  array<string, mixed>  $sharedViewData
     */
    private function writeCards(Mpdf $mpdf, Collection $students, StudentIdCardTemplate $template, array $sharedViewData): void
    {
        // Every card embeds a base64 portrait, so mpdf is fed one page of cards
        // per WriteHTML() call to keep each call's HTML small.
        foreach ($students->chunk(self::CARDS_PER_PAGE) as $pageIndex => $pageStudents) {
            if ($pageIndex > 0) {
                $mpdf->AddPage();
            }

            $cards = $pageStudents->values()->map(fn (StudentProfile $student, int $slot): array => [
                'student' => $student,
                'photo' => $this->photoRenderer->render($student->photo, ringColour: $template->photoRing()),
                ...$this->slotOrigin($slot),
            ]);

            $mpdf->WriteHTML(view('documents.student-id-card-sheet', [...$sharedViewData, 'cards' => $cards])->render());
        }
    }
}
