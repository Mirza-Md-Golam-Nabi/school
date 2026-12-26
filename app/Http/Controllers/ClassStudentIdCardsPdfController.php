<?php

namespace App\Http\Controllers;

use App\Actions\BuildClassStudentIdCardsPdfAction;
use App\Http\Controllers\Concerns\RespondsWithIdCardPdf;
use App\Models\Classes;
use Illuminate\Http\Response;

class ClassStudentIdCardsPdfController extends Controller
{
    use RespondsWithIdCardPdf;

    /**
     * Stream the class's ID cards PDF inline so it opens in the browser for viewing/printing.
     */
    public function view(Classes $class, BuildClassStudentIdCardsPdfAction $action): Response
    {
        return $this->pdfResponse($class, $action, 'inline');
    }

    /**
     * Stream the class's ID cards PDF as a download.
     */
    public function download(Classes $class, BuildClassStudentIdCardsPdfAction $action): Response
    {
        return $this->pdfResponse($class, $action, 'attachment');
    }

    /**
     * Build the PDF holding the ID card (front and back) of every active
     * student in this class, served with the given content disposition.
     */
    private function pdfResponse(Classes $class, BuildClassStudentIdCardsPdfAction $action, string $disposition): Response
    {
        return $this->idCardPdfResponse($action->handle($class), "student-id-cards-{$class->id}.pdf", $disposition);
    }
}
