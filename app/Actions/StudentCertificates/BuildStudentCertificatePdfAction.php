<?php

namespace App\Actions\StudentCertificates;

use App\Enums\MarksheetOrientation;
use App\Models\StudentCertificate;
use App\Support\CertificateSettings;
use App\Support\Concerns\BuildsCertificatePdfs;
use Illuminate\Support\Collection;

class BuildStudentCertificatePdfAction
{
    use BuildsCertificatePdfs;

    /**
     * One certificate on an A4 page. A cancelled one is still printable for
     * the record, stamped as cancelled.
     */
    public function handle(StudentCertificate $certificate, string $language = 'bn'): string
    {
        return $this->handleMany(collect([$certificate]), $language);
    }

    /**
     * Certificates of one type in a single PDF, a page each.
     *
     * @param  Collection<int, StudentCertificate>  $certificates
     */
    public function handleMany(Collection $certificates, string $language = 'bn'): string
    {
        $orientation = CertificateSettings::orientation($certificates->first()->type)->value;

        return $this->renderCertificatePdf(
            'documents.student-certificate',
            $certificates->map(fn (StudentCertificate $certificate): array => [
                'certificate' => $certificate,
                'isLandscape' => $orientation === MarksheetOrientation::Landscape->value,
            ]),
            $language,
            $orientation,
        );
    }
}
