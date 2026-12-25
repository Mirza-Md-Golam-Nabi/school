<?php

namespace App\Filament\Resources\StudentProfiles\Pages;

use App\Filament\Resources\StudentProfiles\Actions\DownloadStudentProfileAction;
use App\Filament\Resources\StudentProfiles\Concerns\HasResetPasswordAction;
use App\Filament\Resources\StudentProfiles\Concerns\HasStudentCertificateActions;
use App\Filament\Resources\StudentProfiles\Concerns\HasTransferCertificateActions;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewStudentProfile extends ViewRecord
{
    use HasResetPasswordAction;
    use HasStudentCertificateActions;
    use HasTransferCertificateActions;

    protected static string $resource = StudentProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Back')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => $this->getRecord()->current_class_id
                    ? StudentProfileResource::getUrl('students-by-class', ['classId' => $this->getRecord()->current_class_id])
                    : StudentProfileResource::getUrl()),

            DownloadStudentProfileAction::make(),

            $this->resetPasswordAction('danger'),

            $this->issueCertificateAction(),

            $this->issuedCertificatesAction(),

            $this->issueTransferCertificateAction(),

            $this->transferCertificatePdfActionGroup(),

            $this->cancelTransferCertificateAction(),

            EditAction::make(),
        ];
    }
}
