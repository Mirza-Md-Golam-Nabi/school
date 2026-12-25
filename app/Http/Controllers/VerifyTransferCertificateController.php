<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShowsCertificateVerification;
use App\Models\TransferCertificate;
use Illuminate\Http\Response;

class VerifyTransferCertificateController extends Controller
{
    use ShowsCertificateVerification;

    public function __invoke(string $code): Response
    {
        return $this->certificateVerificationResponse(TransferCertificate::findByVerificationCode($code), 'ছাড়পত্র');
    }
}
