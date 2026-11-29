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
     * in বাংলা by default or English with ?lang=en.
     */
    public function __invoke(Request $request, TransferCertificate $transferCertificate, BuildTransferCertificatePdfAction $action): Response
    {
        $language = BuildTransferCertificatePdfAction::normalizeLanguage($request->query('lang'));
        $filename = "transfer-certificate-{$transferCertificate->tc_no}-{$language}.pdf";

        return response($action->handle($transferCertificate, $language), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }
}
