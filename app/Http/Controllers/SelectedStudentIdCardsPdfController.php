<?php

namespace App\Http\Controllers;

use App\Actions\BuildClassStudentIdCardsPdfAction;
use App\Http\Controllers\Concerns\RespondsWithIdCardPdf;
use App\Http\Requests\PrintIdCardsRequest;
use Illuminate\Http\Response;

class SelectedStudentIdCardsPdfController extends Controller
{
    use RespondsWithIdCardPdf;

    private const FILENAME = 'student-id-cards-selected.pdf';

    /**
     * Stream the ID cards of the picked students, of any class, inline.
     */
    public function view(PrintIdCardsRequest $request, BuildClassStudentIdCardsPdfAction $action): Response
    {
        return $this->idCardPdfResponse($action->handleSelected($request->selectedIds() ?? []), self::FILENAME, 'inline');
    }

    /**
     * Download the ID cards of the picked students, of any class.
     */
    public function download(PrintIdCardsRequest $request, BuildClassStudentIdCardsPdfAction $action): Response
    {
        return $this->idCardPdfResponse($action->handleSelected($request->selectedIds() ?? []), self::FILENAME, 'attachment');
    }
}
