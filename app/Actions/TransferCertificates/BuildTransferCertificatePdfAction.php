<?php

namespace App\Actions\TransferCertificates;

use App\Models\TransferCertificate;
use App\Support\Concerns\BuildsMpdfDocuments;

class BuildTransferCertificatePdfAction
{
    use BuildsMpdfDocuments;

    /**
     * Render one transfer certificate on an A4 page. A cancelled one is still
     * printable for the record, stamped as cancelled.
     */
    public function handle(TransferCertificate $certificate): string
    {
        $certificate->loadMissing(['student.user', 'class', 'section', 'group']);

        $mpdf = $this->makeMpdf('A4');
        $mpdf->WriteHTML(view('documents.transfer-certificate', ['certificate' => $certificate])->render());

        return $this->outputMpdfString($mpdf);
    }
}
