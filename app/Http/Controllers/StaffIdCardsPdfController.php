<?php

namespace App\Http\Controllers;

use App\Actions\BuildStaffIdCardsPdfAction;
use App\Http\Controllers\Concerns\RespondsWithIdCardPdf;
use App\Http\Requests\PrintIdCardsRequest;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StaffIdCardsPdfController extends Controller
{
    use RespondsWithIdCardPdf;

    /**
     * Stream the ID cards of the picked staff members, or of every active one when
     * none are picked, inline so they open in the browser.
     */
    public function view(PrintIdCardsRequest $request, BuildStaffIdCardsPdfAction $action): Response
    {
        return $this->cardsResponse($request, $action, 'inline');
    }

    /**
     * Download the ID cards of the picked staff members, or of every active one.
     */
    public function download(PrintIdCardsRequest $request, BuildStaffIdCardsPdfAction $action): Response
    {
        return $this->cardsResponse($request, $action, 'attachment');
    }

    /**
     * Stream one person's ID card inline - for the school, or for the person
     * checking their own card.
     */
    public function show(Request $request, StaffProfile $staff, BuildStaffIdCardsPdfAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->ensureMayOpenCard($user, $staff, 'view_staff_profiles');

        return $this->idCardPdfResponse($action->handle($staff), "staff-id-card-{$staff->id}.pdf", 'inline');
    }

    /**
     * @param  'inline'|'attachment'  $disposition
     */
    private function cardsResponse(PrintIdCardsRequest $request, BuildStaffIdCardsPdfAction $action, string $disposition): Response
    {
        $selectedIds = $request->selectedIds();

        return $this->idCardPdfResponse(
            $action->handle(selectedIds: $selectedIds),
            $selectedIds === null ? 'staff-id-cards.pdf' : 'staff-id-cards-selected.pdf',
            $disposition,
        );
    }
}
