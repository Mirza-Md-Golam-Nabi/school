<?php

namespace Database\Factories;

use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Enums\TransferCertificateStatus;
use App\Models\TransferCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransferCertificate>
 */
class TransferCertificateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'issue_date' => today(),
            'leaving_date' => today(),
            'reason' => TransferCertificateReason::AdmissionElsewhere,
            'conduct' => StudentConduct::Good,
            'dues_amount' => 0,
            'status' => TransferCertificateStatus::Issued,
            'previous_student_status' => StudentStatus::Active,
        ];
    }
}
