<?php

namespace App\Actions;

use App\Enums\AdmitCardDesign;
use App\Models\AdmitCard;
use App\Support\Concerns\BuildsMpdfDocuments;

class RenderAdmitCardPdfAction
{
    use BuildsMpdfDocuments;

    /**
     * One admit card as a PDF, in its design and page size - the only place
     * a single card is rendered, so a student's card and the sample the admin
     * looks at before choosing a design are always the same.
     */
    public function handle(AdmitCard $admitCard): string
    {
        $design = $admitCard->design ?? AdmitCardDesign::Compact;

        // Every design is wide (the compact one as wide as A4): on A5 the
        // card fills a landscape page, on A4 it sits at the top.
        $orientation = $admitCard->page_size === 'A5' ? 'L' : 'P';

        $mpdf = $this->makeMpdf($admitCard->page_size ?? 'A4', $orientation);
        $mpdf->WriteHTML(view($design->view(), ['admitCard' => $admitCard])->render());

        return $this->outputMpdfString($mpdf);
    }
}
