<?php

namespace App\Http\Controllers;

use App\Actions\BuildTeacherIdCardsPdfAction;
use App\Http\Controllers\Concerns\RespondsWithIdCardPdf;
use App\Http\Requests\PrintIdCardsRequest;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TeacherIdCardsPdfController extends Controller
{
    use RespondsWithIdCardPdf;

    /**
     * Stream the ID cards of the picked teachers, or of every active one when
     * none are picked, inline so they open in the browser.
     */
    public function view(PrintIdCardsRequest $request, BuildTeacherIdCardsPdfAction $action): Response
    {
        return $this->cardsResponse($request, $action, 'inline');
    }

    /**
     * Download the ID cards of the picked teachers, or of every active one.
     */
    public function download(PrintIdCardsRequest $request, BuildTeacherIdCardsPdfAction $action): Response
    {
        return $this->cardsResponse($request, $action, 'attachment');
    }

    /**
     * Stream one person's ID card inline - for the school, or for the person
     * checking their own card.
     */
    public function show(Request $request, TeacherProfile $teacher, BuildTeacherIdCardsPdfAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->ensureMayOpenCard($user, $teacher, 'view_teacher_profiles');

        return $this->idCardPdfResponse($action->handle($teacher), "teacher-id-card-{$teacher->id}.pdf", 'inline');
    }

    /**
     * @param  'inline'|'attachment'  $disposition
     */
    private function cardsResponse(PrintIdCardsRequest $request, BuildTeacherIdCardsPdfAction $action, string $disposition): Response
    {
        $selectedIds = $request->selectedIds();

        return $this->idCardPdfResponse(
            $action->handle(selectedIds: $selectedIds),
            $selectedIds === null ? 'teacher-id-cards.pdf' : 'teacher-id-cards-selected.pdf',
            $disposition,
        );
    }
}
