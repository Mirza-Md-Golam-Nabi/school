<?php

namespace App\Http\Controllers\Concerns;

use App\Models\SchoolSetting;
use App\Models\StudentCertificate;
use App\Models\TransferCertificate;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * The public page a certificate's QR code (or its typed-in code) opens, so
 * whoever receives it can see it is genuine and not cancelled. Only details
 * printed on the certificate itself are shown.
 */
trait ShowsCertificateVerification
{
    protected function certificateVerificationResponse(TransferCertificate|StudentCertificate|null $certificate, string $documentName): Response
    {
        $certificate?->load(['student.user', 'class', 'section', 'group']);

        $logo = SchoolSetting::get('school_logo');

        return response()->view('verify-certificate', [
            'certificate' => $certificate,
            'documentName' => $documentName,
            'schoolName' => (string) config('app.school_name'),
            'schoolLogoUrl' => filled($logo) ? Storage::disk('public')->url($logo) : null,
        ], $certificate ? 200 : 404);
    }
}
