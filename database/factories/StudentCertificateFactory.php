<?php

namespace Database\Factories;

use App\Enums\CertificateStatus;
use App\Enums\StudentCertificateType;
use App\Models\StudentCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentCertificate>
 */
class StudentCertificateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => StudentCertificateType::Studentship,
            'issue_date' => today(),
            'is_current_student' => true,
            'student_name' => fake()->name(),
            'content' => [
                'bn' => ['title' => 'প্রত্যয়নপত্র', 'body' => 'প্রত্যয়ন'],
                'en' => ['title' => 'STUDENTSHIP CERTIFICATE', 'body' => 'Certified'],
            ],
            'status' => CertificateStatus::Issued,
        ];
    }
}
