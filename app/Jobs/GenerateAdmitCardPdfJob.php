<?php

namespace App\Jobs;

use App\Actions\NotifyPdfGenerationFinishedAction;
use App\Actions\RenderAdmitCardPdfAction;
use App\Models\AdmitCard;
use App\Models\AdmitCardBundle;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateAdmitCardPdfJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $admitCardId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $admitCard = AdmitCard::with(['student.user', 'student.class', 'student.section', 'student.group', 'student.optionalSubjects', 'exam.examType', 'exam.schedules' => fn ($query) => $query->inExamDateOrder(), 'exam.schedules.subject'])
            ->findOrFail($this->admitCardId);

        if ($admitCard->file_path && Storage::disk('local')->exists($admitCard->file_path)) {
            Storage::disk('local')->delete($admitCard->file_path);
        }

        $path = "documents/admit_cards/{$admitCard->exam->session_year}/{$admitCard->exam_id}/{$admitCard->student_id}.pdf";
        Storage::disk('local')->put($path, app(RenderAdmitCardPdfAction::class)->handle($admitCard));

        $admitCard->update([
            'file_path' => $path,
            ...AdmitCard::generatedAttributes(),
        ]);

        app(NotifyPdfGenerationFinishedAction::class)->handle(AdmitCardBundle::class, $admitCard->exam_id);
    }

    /**
     * Show the admit card as failed, so the page stops waiting for it.
     */
    public function failed(?Throwable $exception): void
    {
        $admitCard = AdmitCard::find($this->admitCardId);

        if (! $admitCard) {
            return;
        }

        $admitCard->markGenerationFailed();

        app(NotifyPdfGenerationFinishedAction::class)->handle(AdmitCardBundle::class, $admitCard->exam_id);
    }
}
