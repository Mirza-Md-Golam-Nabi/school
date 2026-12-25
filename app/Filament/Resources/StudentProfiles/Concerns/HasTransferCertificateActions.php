<?php

namespace App\Filament\Resources\StudentProfiles\Concerns;

use App\Actions\TransferCertificates\IssueTransferCertificateAction;
use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Filament\Resources\TransferCertificates\Tables\TransferCertificatesTable;
use App\Filament\Resources\TransferCertificates\TransferCertificateResource;
use App\Models\StudentProfile;
use App\Models\TransferCertificate;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Issue / download / cancel a student's transfer certificate from their
 * profile page.
 */
trait HasTransferCertificateActions
{
    protected function issuedTransferCertificate(): ?TransferCertificate
    {
        /** @var StudentProfile $student */
        $student = $this->getRecord();

        return $student->transferCertificates()->issued()->latest('id')->first();
    }

    protected function issueTransferCertificateAction(): Action
    {
        return Action::make('issueTc')
            ->label('Issue TC')
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->color('warning')
            ->visible(fn (): bool => TransferCertificateResource::canIssue()
                && $this->getRecord()->status === StudentStatus::Active
                && $this->issuedTransferCertificate() === null)
            ->modalHeading('Issue Transfer Certificate')
            ->modalWidth('lg')
            ->schema([
                CertificateActions::duesWarning('TC দেওয়া যাবে, তবে "সকল পাওনা পরিশোধিত" লাইন ছাপা হবে না।'),
                Select::make('reason')
                    ->label('প্রতিষ্ঠান ত্যাগের কারণ')
                    ->options(TransferCertificateReason::class)
                    ->required()
                    ->live(),
                Textarea::make('reason_note')
                    ->label('বিস্তারিত')
                    ->rows(2)
                    ->maxLength(255)
                    ->required(fn (Get $get): bool => CertificateActions::enumValue($get('reason')) === TransferCertificateReason::Other->value),
                Select::make('conduct')
                    ->label('আচরণ ও চরিত্র')
                    ->options(StudentConduct::class)
                    ->default(StudentConduct::Good->value)
                    ->required(),
                DatePicker::make('leaving_date')
                    ->label('প্রতিষ্ঠান ত্যাগের তারিখ')
                    ->default(today())
                    ->required(),
                DatePicker::make('issue_date')
                    ->label('TC দেওয়ার তারিখ')
                    ->default(today())
                    ->required(),
            ])
            ->action(function (array $data): void {
                $certificate = app(IssueTransferCertificateAction::class)->handle($this->getRecord(), [
                    'reason' => TransferCertificateReason::from(CertificateActions::enumValue($data['reason'])),
                    'reason_note' => $data['reason_note'] ?? null,
                    'conduct' => StudentConduct::from(CertificateActions::enumValue($data['conduct'])),
                    'leaving_date' => $data['leaving_date'],
                    'issue_date' => $data['issue_date'],
                ], auth()->user());

                $this->getRecord()->refresh();

                CertificateActions::issuedNotification($certificate)
                    ->title("TC দেওয়া হয়েছে ({$certificate->tc_no})")
                    ->body('শিক্ষার্থী এখন Transferred, আর লগইন করতে পারবে না।')
                    ->send();
            });
    }

    protected function transferCertificatePdfActionGroup(): ActionGroup
    {
        return TransferCertificatesTable::pdfActionGroup(fn (): ?TransferCertificate => $this->issuedTransferCertificate())
            ->visible(fn (): bool => TransferCertificateResource::canViewAny() && $this->issuedTransferCertificate() !== null);
    }

    protected function cancelTransferCertificateAction(): Action
    {
        return TransferCertificatesTable::cancelAction(fn (): ?TransferCertificate => $this->issuedTransferCertificate())
            ->after(fn () => $this->getRecord()->refresh());
    }
}
