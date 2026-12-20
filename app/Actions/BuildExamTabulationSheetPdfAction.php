<?php

namespace App\Actions;

use App\Models\Exam;
use App\Models\Section;
use App\Models\StudentMeritRanking;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;

class BuildExamTabulationSheetPdfAction
{
    use BuildsMpdfDocuments;

    public function __construct(
        private readonly BuildExamTabulationSheetDetail $buildDetail,
    ) {}

    private const PAGE_SIZES = ['A4', 'A3', 'Legal'];

    private const ORIENTATIONS = ['P', 'L'];

    /**
     * Build this exam's tabulation sheet PDF - one flat table for Primary/Class
     * 6-8, or one table per group for Class 9-10 - from the already-calculated
     * StudentMeritRanking rows.
     *
     * $pageSize/$orientation come from the user's download-modal choice; an
     * unrecognized/omitted $orientation falls back to the layout's own
     * auto-detected orientation (portrait for Primary, landscape otherwise).
     * $subjectLanguage controls only the subject names printed on the PDF
     * (via Subject::display_name) - independent of the admin's own UI locale.
     *
     * $section limits the sheet to one section; $separateSections keeps the
     * whole class but starts each section on a page of its own.
     */
    public function handle(
        Exam $exam,
        string $pageSize = 'A4',
        ?string $orientation = null,
        string $subjectLanguage = 'en',
        ?Section $section = null,
        bool $separateSections = false,
    ): string {
        $details = $this->details($exam, $section, $separateSections);

        abort_if($details === [], 404, $section === null
            ? 'এই exam-এর জন্য এখনো ranking calculate করা হয়নি।'
            : 'এই সেকশনের কোনো student-এর ranking নেই।');

        $resolvedPageSize = in_array($pageSize, self::PAGE_SIZES, true) ? $pageSize : 'A4';
        $resolvedOrientation = in_array($orientation, self::ORIENTATIONS, true) ? $orientation : $details[0]['orientation'];

        $mpdf = $this->makeMpdf($resolvedPageSize, $resolvedOrientation);

        $currentLocale = App::getLocale();
        App::setLocale(array_key_exists($subjectLanguage, config('app.available_locales')) ? $subjectLanguage : 'en');

        try {
            foreach ($details as $index => $detail) {
                if ($index > 0) {
                    $mpdf->AddPage();
                }

                $mpdf->WriteHTML(view($detail['view'], $detail)->render());
            }
        } finally {
            App::setLocale($currentLocale);
        }

        return $this->outputMpdfString($mpdf);
    }

    /**
     * The sheets the PDF is made of, one after another: one, or one per
     * section by name - students without a section come last.
     *
     * @return list<array<string, mixed>>
     */
    private function details(Exam $exam, ?Section $section, bool $separateSections): array
    {
        $rankings = $this->buildDetail->rankings($exam);

        if ($section !== null) {
            $rankings = $rankings->where('section_id', $section->id);
        }

        if ($rankings->isEmpty()) {
            return [];
        }

        if ($section !== null || ! $separateSections) {
            return [$this->buildDetail->handle($exam, $rankings, $section)];
        }

        return $rankings
            ->groupBy(fn (StudentMeritRanking $ranking): string => (string) $ranking->section?->id)
            ->sortBy(fn (Collection $sectionRankings): array => [$sectionRankings->first()->section === null, $sectionRankings->first()->section?->name])
            ->map(fn (Collection $sectionRankings): array => $this->buildDetail->handle($exam, $sectionRankings, $sectionRankings->first()->section))
            ->values()
            ->all();
    }
}
