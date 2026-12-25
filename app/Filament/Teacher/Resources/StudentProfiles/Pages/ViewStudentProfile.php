<?php

namespace App\Filament\Teacher\Resources\StudentProfiles\Pages;

use App\Filament\Resources\StudentProfiles\Actions\DownloadStudentProfileAction;
use App\Filament\Resources\StudentProfiles\Pages\ViewStudentProfile as AdminViewStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;

/**
 * The admin's student View page for a class teacher - the same profile, read
 * only, with the profile PDF and (when the admin allows them) certificates and
 * Edit. Password reset stays on the class student list; transfer certificates stay with the admin.
 */
class ViewStudentProfile extends AdminViewStudentProfile
{
    protected static string $resource = StudentProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Back')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(StudentProfileResource::getIndexUrl()),

            DownloadStudentProfileAction::make(),

            $this->issueCertificateAction(),

            $this->issuedCertificatesAction(),

            EditAction::make(),
        ];
    }
}
