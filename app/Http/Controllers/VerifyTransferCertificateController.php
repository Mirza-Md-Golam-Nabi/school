<?php

namespace App\Http\Controllers;

use App\Models\SchoolSetting;
use App\Models\TransferCertificate;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * The public page a transfer certificate's QR code (or its typed-in code)
 * opens, so the receiving school can see the certificate is genuine and not
 * cancelled. Only the details printed on the certificate itself are shown —
 * no contact details, no fees.
 */
class VerifyTransferCertificateController extends Controller
{
    public function __invoke(string $code): Response
    {
        $certificate = TransferCertificate::findByVerificationCode($code)
            ?->load(['student.user', 'class', 'section', 'group']);

        $logo = SchoolSetting::get('school_logo');

        return response()->view('verify-transfer-certificate', [
            'certificate' => $certificate,
            'schoolName' => (string) config('app.school_name'),
            'schoolLogoUrl' => filled($logo) ? Storage::disk('public')->url($logo) : null,
        ], $certificate ? 200 : 404);
    }
}
