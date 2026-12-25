<?php

namespace App\Http\Controllers;

use App\Actions\TransferCertificates\BuildTransferCertificatePdfAction;
use App\Http\Controllers\Concerns\RespondsWithCertificatePdf;
use App\Models\TransferCertificate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TransferCertificatePdfController extends Controller
{
    use RespondsWithCertificatePdf;

    /**
     * Stream a transfer certificate as a PDF (reprints show what was issued),
     * in বাংলা by default or English with ?lang=en.
     */
    public function __invoke(Request $request, TransferCertificate $transferCertificate, BuildTransferCertificatePdfAction $action): Response
    {
        $language = BuildTransferCertificatePdfAction::normalizeLanguage($request->query('lang'));

        return $this->certificatePdfResponse(
            $request,
            $action->handle($transferCertificate, $language),
            "transfer-certificate-{$transferCertificate->tc_no}-{$language}.pdf",
        );
    }
}
