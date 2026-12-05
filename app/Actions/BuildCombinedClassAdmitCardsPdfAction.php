<?php

namespace App\Actions;

use App\Enums\AdmitCardDesign;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Support\AdmitCardBranding;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Mpdf\Mpdf;

class BuildCombinedClassAdmitCardsPdfAction
{
    use BuildsMpdfDocuments;

    /**
     * Extra room (mm) a row must have before it is written on the current
     * page, so a slightly taller row (a long name) still fits.
     */
    private const ROW_FIT_TOLERANCE_MM = 1.0;

    /**
     * Routine cards are wide and tall: two per A4 page, one above the other.
     */
    private const ROUTINE_CARDS_PER_PAGE = 2;

    /**
     * Compact cards are as wide as the page: three per A4 page, one above the other.
     */
    private const COMPACT_CARDS_PER_PAGE = 3;

    /**
     * Combine every already-generated admit card for this class + exam into one
     * PDF sheet - simple cards two side by side per row, four rows (eight
     * cards) per A4 page; then compact cards three per page; then cards with
     * the routine two per page. Each design starts on its own page.
     */
    public function handle(Classes $class, Exam $exam): string
    {
        $admitCards = $this->loadAdmitCards($this->admitCardsQuery($class->id, $exam)->where('is_generated', true));

        abort_if($admitCards->isEmpty(), 404, 'এই ক্লাস ও exam-এর জন্য এখনো কোনো admit card generate করা হয়নি।');

        return $this->render($admitCards);
    }

    /**
     * Build the ready-made bundle PDF of this exam's class. Unlike handle(), it
     * includes every admit card record of the exam - not only those whose own
     * PDF job has already finished - because the bundle job runs alongside them.
     *
     * @return array{pdf: ?string, card_count: int}
     */
    public function buildBundle(Exam $exam): array
    {
        $admitCards = $this->loadAdmitCards($this->admitCardsQuery($exam->class_id, $exam));

        if ($admitCards->isEmpty()) {
            return ['pdf' => null, 'card_count' => 0];
        }

        return ['pdf' => $this->render($admitCards), 'card_count' => $admitCards->count()];
    }

    /**
     * Every admit card record of this exam whose student is in the class -
     * the same set a stored bundle covers, so its count tells whether the
     * bundle is still up to date.
     *
     * @return Builder<AdmitCard>
     */
    public function admitCardsQuery(int $classId, Exam $exam): Builder
    {
        return AdmitCard::where('exam_id', $exam->id)
            ->whereHas('student', fn (Builder $query) => $query->where('current_class_id', $classId));
    }

    /**
     * @param  Builder<AdmitCard>  $query
     * @return Collection<int, AdmitCard>
     */
    private function loadAdmitCards(Builder $query): Collection
    {
        return $query
            ->with(['student.user', 'student.class', 'student.section', 'student.group', 'student.optionalSubjects', 'exam.examType', 'exam.schedules' => fn ($query) => $query->inExamDateOrder(), 'exam.schedules.subject'])
            ->orderedByStudentRoll()
            ->get();
    }

    /**
     * @param  Collection<int, AdmitCard>  $admitCards
     */
    private function render(Collection $admitCards): string
    {
        $mpdf = $this->makeMpdf();

        $cardsByDesign = $admitCards->groupBy(fn (AdmitCard $admitCard): string => ($admitCard->design ?? AdmitCardDesign::Simple)->value);
        $simpleCards = $cardsByDesign->get(AdmitCardDesign::Simple->value, collect())->values();
        $compactCards = $cardsByDesign->get(AdmitCardDesign::Compact->value, collect())->values();
        $routineCards = $cardsByDesign->get(AdmitCardDesign::WithRoutine->value, collect())->values();

        $this->writeSimpleCards($mpdf, $simpleCards);

        $branding = AdmitCardBranding::fromSettings();

        $this->writeStackedCards($mpdf, $compactCards, 'documents.admit-card-compact-sheet', self::COMPACT_CARDS_PER_PAGE, $branding, startOnNewPage: $simpleCards->isNotEmpty());
        $this->writeStackedCards($mpdf, $routineCards, 'documents.admit-card-routine-sheet', self::ROUTINE_CARDS_PER_PAGE, $branding, startOnNewPage: $simpleCards->isNotEmpty() || $compactCards->isNotEmpty());

        return $this->outputMpdfString($mpdf);
    }

    /**
     * @param  Collection<int, AdmitCard>  $admitCards
     */
    private function writeSimpleCards(Mpdf $mpdf, Collection $admitCards): void
    {
        // Feed mpdf one row (2 cards) per WriteHTML() call so each call's HTML
        // stays small; images are local file paths (PdfImage), not base64.
        // A row goes to a new page only when the tallest row so far no longer
        // fits, so a page holds as many rows as really fit (four on A4).
        $pageBottom = $mpdf->h - $mpdf->bMargin;
        $tallestRowHeight = 0.0;

        foreach ($admitCards->chunk(2)->values() as $rowIndex => $row) {
            $isFirstRowOnPage = $rowIndex === 0;

            if (! $isFirstRowOnPage && $mpdf->y + $tallestRowHeight > $pageBottom) {
                $mpdf->AddPage();
                $isFirstRowOnPage = true;
            }

            // Before the first write there is no page yet, so nothing to measure from.
            $rowPage = $mpdf->page;
            $rowTop = $rowPage > 0 ? $mpdf->y : null;

            $mpdf->WriteHTML(view('documents.admit-card-sheet', [
                'admitCards' => $row->values(),
                'isFirstRowOnPage' => $isFirstRowOnPage,
            ])->render());

            if ($rowTop !== null && $mpdf->page === $rowPage) {
                $tallestRowHeight = max($tallestRowHeight, $mpdf->y - $rowTop + self::ROW_FIT_TOLERANCE_MM);
            }
        }
    }

    /**
     * Full-width cards (compact or with the routine), a fixed number per
     * page, one above the other - one WriteHTML() call per page.
     *
     * @param  Collection<int, AdmitCard>  $admitCards
     */
    private function writeStackedCards(Mpdf $mpdf, Collection $admitCards, string $view, int $cardsPerPage, AdmitCardBranding $branding, bool $startOnNewPage): void
    {
        foreach ($admitCards->chunk($cardsPerPage)->values() as $pageIndex => $page) {
            if ($pageIndex > 0 || $startOnNewPage) {
                $mpdf->AddPage();
            }

            $mpdf->WriteHTML(view($view, ['admitCards' => $page->values(), 'branding' => $branding])->render());
        }
    }
}
