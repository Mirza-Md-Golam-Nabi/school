<?php

namespace App\Actions\StudentCertificates;

use App\Models\StudentCertificate;
use App\Support\Concerns\BuildsCertificatePdfs;

class BuildStudentCertificatePdfAction
{
    use BuildsCertificatePdfs;

    /**
     * One certificate on an A4 page. A cancelled one is still printable for
     * the record, stamped as cancelled.
     */
    public function handle(StudentCertificate $certificate, string $language = 'bn'): string
    {
        return $this->renderCertificatePdf(
            'documents.student-certificate',
            ['certificate' => $certificate],
            $language,
            $certificate->type->orientation(),
        );
    }
}
