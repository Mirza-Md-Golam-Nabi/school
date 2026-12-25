<?php

namespace App\Support\Concerns;

use App\Support\DocumentLocale;

/**
 * Renders a certificate on A4 in বাংলা ('bn') or English ('en'), shared by
 * transfer certificates and student certificates.
 */
trait BuildsCertificatePdfs
{
    use BuildsMpdfDocuments;

    public const LANGUAGES = ['bn' => 'বাংলা', 'en' => 'English'];

    public static function normalizeLanguage(?string $language): string
    {
        return array_key_exists((string) $language, self::LANGUAGES) ? (string) $language : 'bn';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function renderCertificatePdf(string $view, array $data, string $language, string $orientation = 'P'): string
    {
        return DocumentLocale::using(self::normalizeLanguage($language), function () use ($view, $data, $orientation): string {
            $mpdf = $this->makeMpdf('A4', $orientation);
            $mpdf->WriteHTML(view($view, $data)->render());

            return $this->outputMpdfString($mpdf);
        });
    }
}
