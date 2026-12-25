<?php

namespace App\Actions\TransferCertificates;

use App\Models\TransferCertificate;
use App\Support\Concerns\BuildsCertificatePdfs;

class BuildTransferCertificatePdfAction
{
    use BuildsCertificatePdfs;

    /**
     * Render one transfer certificate on an A4 page, in বাংলা ('bn') or
     * English ('en'). A cancelled one is still printable for the record,
     * stamped as cancelled.
     */
    public function handle(TransferCertificate $certificate, string $language = 'bn'): string
    {
        $certificate->loadMissing(['student.user', 'class', 'section', 'group']);

        return $this->renderCertificatePdf('documents.transfer-certificate', [['certificate' => $certificate]], $language);
    }
}
