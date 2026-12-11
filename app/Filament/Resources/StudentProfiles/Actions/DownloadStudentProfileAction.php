<?php

namespace App\Filament\Resources\StudentProfiles\Actions;

use App\Models\StudentProfile;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * "Profile (PDF)" - downloads one student's profile. Used on the admin's
 * student View page and the class teacher's student list and View page; the
 * route's `download-student-profile` gate decides who may download it.
 */
class DownloadStudentProfileAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'downloadStudentProfile';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Profile (PDF)')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->color('info')
            ->url(fn (StudentProfile $record): string => route('student-profile.download', ['student' => $record]));
    }
}
