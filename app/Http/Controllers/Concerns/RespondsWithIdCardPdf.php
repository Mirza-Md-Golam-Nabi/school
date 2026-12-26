<?php

namespace App\Http\Controllers\Concerns;

use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Response;

trait RespondsWithIdCardPdf
{
    /**
     * @param  'inline'|'attachment'  $disposition
     */
    protected function idCardPdfResponse(string $pdf, string $filename, string $disposition): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    /**
     * People may always open their own card; anyone else's only when they run
     * the school from the admin panel and may see that kind of profile.
     */
    protected function ensureMayOpenCard(User $user, TeacherProfile|StaffProfile $profile, string $permission): void
    {
        if ($profile->user_id === $user->id) {
            return;
        }

        abort_unless($user->canAccessPanel(Filament::getPanel('admin')) && $user->can($permission), 403);
    }
}
