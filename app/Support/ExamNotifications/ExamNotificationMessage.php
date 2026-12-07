<?php

namespace App\Support\ExamNotifications;

use App\Models\StudentProfile;

/**
 * What one student gets from an exam notification: the push text for the
 * student's app and the SMS texts for the guardian (usually one; one per
 * subject when the subject-marks template describes a single subject).
 */
final readonly class ExamNotificationMessage
{
    public function __construct(
        public StudentProfile $student,
        public string $pushBody,
        /** @var list<string> */
        public array $smsTexts,
    ) {}
}
