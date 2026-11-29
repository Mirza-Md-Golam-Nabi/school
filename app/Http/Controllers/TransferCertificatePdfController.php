<?php

namespace App\Http\Controllers;

use App\Actions\TransferCertificates\BuildTransferCertificatePdfAction;
use App\Models\TransferCertificate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TransferCertificatePdfController extends Controller
{
    /**
     * Stream a transfer certificate as a PDF (reprints show what was issued),
     * in বাংলা by default or English with ?lang=en — opened in the browser,
     * or saved as a file with ?download=1.
     */
    public function __invoke(Request $request, TransferCertificate $transferCertificate, BuildTransferCertificatePdfAction $action): Response
    {
        $language = BuildTransferCertificatePdfAction::normalizeLanguage($request->query('lang'));
        $filename = "transfer-certificate-{$transferCertificate->tc_no}-{$language}.pdf";

        return response($action->handle($transferCertificate, $language), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"{$filename}\"",
        ]);
    }
}
