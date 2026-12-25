<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShowsCertificateVerification;
use App\Models\StudentCertificate;
use Illuminate\Http\Response;

class VerifyStudentCertificateController extends Controller
{
    use ShowsCertificateVerification;

    public function __invoke(string $code): Response
    {
        $certificate = StudentCertificate::findByVerificationCode($code);

        return $this->certificateVerificationResponse($certificate, $certificate?->content['bn']['title'] ?? 'সনদ');
    }
}
