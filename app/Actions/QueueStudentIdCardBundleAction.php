<?php

namespace App\Actions;

use App\Jobs\GenerateStudentIdCardBundlePdfJob;
use App\Models\StudentIdCardBundle;
use App\Models\User;
use Illuminate\Support\Str;

class QueueStudentIdCardBundleAction
{
    /**
     * Mark the all-classes student ID card PDF not-ready with a fresh token and
     * queue its rebuild - the token stops a job from an older run overwriting it.
     */
    public function handle(User $requestedBy): StudentIdCardBundle
    {
        $generationToken = (string) Str::uuid();

        $bundle = StudentIdCardBundle::current() ?? new StudentIdCardBundle;

        $bundle->fill([
            'is_generated' => false,
            'generation_token' => $generationToken,
            'requested_by_id' => $requestedBy->id,
            'failed_at' => null,
        ])->save();

        GenerateStudentIdCardBundlePdfJob::dispatch($bundle->id, $generationToken);

        return $bundle;
    }
}
