<?php

namespace App\Actions\TransferCertificates;

use App\Models\TransferCertificate;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Support\Facades\App;

class BuildTransferCertificatePdfAction
{
    use BuildsMpdfDocuments;

    public const LANGUAGES = ['bn' => 'বাংলা', 'en' => 'English'];

    /**
     * Render one transfer certificate on an A4 page, in বাংলা ('bn') or
     * English ('en'). A cancelled one is still printable for the record,
     * stamped as cancelled.
     */
    public function handle(TransferCertificate $certificate, string $language = 'bn'): string
    {
        $certificate->loadMissing(['student.user', 'class', 'section', 'group']);

        $currentLocale = App::getLocale();
        App::setLocale(self::normalizeLanguage($language));

        try {
            $mpdf = $this->makeMpdf('A4');
            $mpdf->WriteHTML(view('documents.transfer-certificate', ['certificate' => $certificate])->render());

            return $this->outputMpdfString($mpdf);
        } finally {
            App::setLocale($currentLocale);
        }
    }

    public static function normalizeLanguage(?string $language): string
    {
        return array_key_exists((string) $language, self::LANGUAGES) ? (string) $language : 'bn';
    }
}
