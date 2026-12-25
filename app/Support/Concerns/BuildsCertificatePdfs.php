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
     * One page for each item of $pages, the data of the view.
     *
     * @param  iterable<array<string, mixed>>  $pages
     */
    protected function renderCertificatePdf(string $view, iterable $pages, string $language, string $orientation = 'P'): string
    {
        return DocumentLocale::using(self::normalizeLanguage($language), function () use ($view, $pages, $orientation): string {
            $mpdf = $this->makeMpdf('A4', $orientation);
            $isFirstPage = true;

            foreach ($pages as $data) {
                if (! $isFirstPage) {
                    $mpdf->AddPage();
                }

                $mpdf->WriteHTML(view($view, $data)->render());
                $isFirstPage = false;
            }

            return $this->outputMpdfString($mpdf);
        });
    }
}
