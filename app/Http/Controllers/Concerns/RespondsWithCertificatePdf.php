<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

trait RespondsWithCertificatePdf
{
    /**
     * The PDF opened in the browser, or saved as a file with ?download=1.
     */
    protected function certificatePdfResponse(Request $request, string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"{$filename}\"",
        ]);
    }
}
