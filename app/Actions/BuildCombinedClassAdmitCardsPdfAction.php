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
     * Routine cards are wide and tall: two per A4 page, one above the other.
     */
    private const ROUTINE_CARDS_PER_PAGE = 2;

    /**
     * Compact cards are as wide as the page: three per A4 page, one above the other.
     */
    private const COMPACT_CARDS_PER_PAGE = 3;

    /**
     * Combine every already-generated admit card for this class + exam into one
     * PDF sheet - compact cards three per A4 page, then cards with the
     * routine two per page. Each design starts on its own page.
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

        $cardsByDesign = $admitCards->groupBy(fn (AdmitCard $admitCard): string => ($admitCard->design ?? AdmitCardDesign::Compact)->value);
        $compactCards = $cardsByDesign->get(AdmitCardDesign::Compact->value, collect())->values();
        $routineCards = $cardsByDesign->get(AdmitCardDesign::WithRoutine->value, collect())->values();

        $branding = AdmitCardBranding::fromSettings();

        $this->writeStackedCards($mpdf, $compactCards, 'documents.admit-card-compact-sheet', self::COMPACT_CARDS_PER_PAGE, $branding, startOnNewPage: false);
        $this->writeStackedCards($mpdf, $routineCards, 'documents.admit-card-routine-sheet', self::ROUTINE_CARDS_PER_PAGE, $branding, startOnNewPage: $compactCards->isNotEmpty());

        return $this->outputMpdfString($mpdf);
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
