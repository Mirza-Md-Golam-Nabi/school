<?php

namespace App\Http\Controllers;

use App\Actions\TransferCertificates\BuildTransferCertificatePdfAction;
use App\Models\TransferCertificate;
use Illuminate\Http\Response;

class TransferCertificatePdfController extends Controller
{
    /**
     * Stream a transfer certificate as a PDF (reprints show what was issued).
     */
    public function __invoke(TransferCertificate $transferCertificate, BuildTransferCertificatePdfAction $action): Response
    {
        $filename = "transfer-certificate-{$transferCertificate->tc_no}.pdf";

        return response($action->handle($transferCertificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }
}
