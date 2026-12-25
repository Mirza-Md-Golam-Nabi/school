<?php

namespace App\Http\Controllers;

use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
use App\Http\Controllers\Concerns\RespondsWithCertificatePdf;
use App\Models\StudentCertificate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StudentCertificatePdfController extends Controller
{
    use RespondsWithCertificatePdf;

    /**
     * Stream a student certificate as a PDF, in বাংলা by default or English
     * with ?lang=en.
     */
    public function __invoke(Request $request, StudentCertificate $studentCertificate, BuildStudentCertificatePdfAction $action): Response
    {
        $language = BuildStudentCertificatePdfAction::normalizeLanguage($request->query('lang'));

        return $this->certificatePdfResponse(
            $request,
            $action->handle($studentCertificate, $language),
            "certificate-{$studentCertificate->certificate_no}-{$language}.pdf",
        );
    }
}
