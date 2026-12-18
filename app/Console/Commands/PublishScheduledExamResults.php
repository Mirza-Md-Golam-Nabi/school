<?php

namespace App\Console\Commands;

use App\Actions\PublishScheduledExamResultsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('exams:publish-scheduled')]
#[Description('Publishes the exam results whose scheduled time has come; a class with marks still missing is held back and the admins are told.')]
class PublishScheduledExamResults extends Command
{
    public function handle(PublishScheduledExamResultsAction $publishScheduledResults): int
    {
        $result = $publishScheduledResults->handle();

        $this->line(count($result['published']).' published, '.count($result['blocked']).' held back.');

        return self::SUCCESS;
    }
}
