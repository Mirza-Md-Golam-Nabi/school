<?php

namespace App\Jobs;

use App\Actions\BuildStudentMarksDetail;
use App\Actions\NotifyPdfGenerationFinishedAction;
use App\Enums\MarksheetOrientation;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Models\StudentMeritRanking;
use App\Support\Concerns\BuildsMpdfDocuments;
use App\Support\MarksheetLayout;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateMarksheetPdfJob implements ShouldQueue
{
    use BuildsMpdfDocuments;
    use Queueable;

    /**
     * $subjectLanguage controls the marksheet's document language (subject
     * names, labels, and numerals) - independent of whoever's admin UI
     * locale triggered the generation, since this is baked into the stored PDF.
     *
     * $orientation ("P" / "L") is the page orientation; null keeps the one
     * the marksheet was last generated in, else the class's marksheet setting.
     */
    public function __construct(public int $marksheetId, public string $subjectLanguage = 'en', public ?string $orientation = null)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $marksheet = Marksheet::with(['student.user', 'student.class', 'student.section', 'exam.examType', 'exam.class'])
            ->findOrFail($this->marksheetId);

        $orientation = (MarksheetOrientation::tryFrom((string) $this->orientation)
            ?? MarksheetOrientation::tryFrom((string) $marksheet->orientation)
            ?? MarksheetLayout::orientation($marksheet->exam?->class))->value;

        $ranking = StudentMeritRanking::where('exam_id', $marksheet->exam_id)
            ->where('student_id', $marksheet->student_id)
            ->firstOrFail();

        if ($marksheet->file_path && Storage::disk('local')->exists($marksheet->file_path)) {
            Storage::disk('local')->delete($marksheet->file_path);
        }

        $currentLocale = App::getLocale();
        App::setLocale(array_key_exists($this->subjectLanguage, config('app.available_locales')) ? $this->subjectLanguage : 'en');

        try {
            ['rows' => $rows, 'summary' => $summary] = app(BuildStudentMarksDetail::class)->handle($ranking);

            $html = view('documents.marksheet', [
                'marksheet' => $marksheet,
                'rows' => $rows,
                'summary' => $summary,
                'orientation' => $orientation,
            ])->render();
        } finally {
            App::setLocale($currentLocale);
        }

        $mpdf = $this->makeMpdf('A4', $orientation);
        $mpdf->WriteHTML($html);

        $path = "documents/marksheets/{$marksheet->exam->session_year}/{$marksheet->exam_id}/{$marksheet->student_id}.pdf";
        Storage::disk('local')->put($path, $this->outputMpdfString($mpdf));

        $marksheet->update([
            'file_path' => $path,
            'orientation' => $orientation,
            ...Marksheet::generatedAttributes(),
        ]);

        app(NotifyPdfGenerationFinishedAction::class)->handle(MarksheetBundle::class, $marksheet->exam_id);
    }

    /**
     * Show the marksheet as failed, so the page stops waiting for it.
     */
    public function failed(?Throwable $exception): void
    {
        $marksheet = Marksheet::find($this->marksheetId);

        if (! $marksheet) {
            return;
        }

        $marksheet->markGenerationFailed();

        app(NotifyPdfGenerationFinishedAction::class)->handle(MarksheetBundle::class, $marksheet->exam_id);
    }
}
