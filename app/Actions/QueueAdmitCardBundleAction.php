<?php

namespace App\Actions;

use App\Jobs\GenerateAdmitCardBundlePdfJob;
use App\Models\AdmitCardBundle;
use App\Models\Exam;
use Illuminate\Support\Str;

class QueueAdmitCardBundleAction
{
    /**
     * Mark the exam's combined admit card PDF not-ready with a fresh token and
     * queue its rebuild - the token stops a job from an older run overwriting it.
     * $notifyUserId is told once the exam's cards are all done.
     */
    public function handle(Exam $exam, ?int $notifyUserId = null): void
    {
        $generationToken = (string) Str::uuid();

        $bundle = AdmitCardBundle::updateOrCreate(
            ['exam_id' => $exam->id],
            [
                'generation_token' => $generationToken,
                ...AdmitCardBundle::queuedAttributes(),
                ...($notifyUserId !== null ? ['notify_user_id' => $notifyUserId] : []),
            ],
        );

        GenerateAdmitCardBundlePdfJob::dispatch($bundle->id, $generationToken);
    }
}
