<?php

namespace App\Filament\Resources\StudentProfiles\Concerns;

use App\Actions\StudentCertificates\IssueStudentCertificateAction;
use App\Enums\CertificatePurpose;
use App\Enums\StudentCertificateType;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Support\ClassTeacherAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

/**
 * Issue a certificate to a student and reprint the earlier ones, from the
 * profile page of the admin panel and of the class teacher.
 */
trait HasStudentCertificateActions
{
    protected function issueCertificateAction(): Action
    {
        return Action::make('issueCertificate')
            ->label('Issue Certificate')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('success')
            ->visible(fn (): bool => ClassTeacherAccess::canIssueCertificatesTo(auth()->user(), $this->getRecord()))
            ->modalHeading('Issue Certificate')
            ->modalDescription('শিক্ষার্থীর status বা লগইন বদলাবে না।')
            ->modalWidth('lg')
            ->schema([
                CertificateActions::duesWarning('সনদ দেওয়া যাবে।'),
                Select::make('type')
                    ->label('কোন কাগজ')
                    ->options(StudentCertificateType::class)
                    ->default(StudentCertificateType::Studentship->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                Select::make('purpose')
                    ->label('কী কাজে লাগবে')
                    ->options(CertificatePurpose::class)
                    ->placeholder('উল্লেখ থাকবে না')
                    ->live(),
                TextInput::make('purpose_note')
                    ->label('কাজটি লিখুন')
                    ->helperText('যেমন লিখবেন তেমনই ছাপা হবে।')
                    ->maxLength(150)
                    ->required()
                    ->visible(fn (Get $get): bool => CertificateActions::enumValue($get('purpose')) === CertificatePurpose::Other->value),
                DatePicker::make('issue_date')
                    ->label('দেওয়ার তারিখ')
                    ->default(today())
                    ->required(),
            ])
            ->action(function (array $data): void {
                $purpose = CertificateActions::enumValue($data['purpose'] ?? null);

                $certificate = app(IssueStudentCertificateAction::class)->handle(
                    $this->getRecord(),
                    StudentCertificateType::from(CertificateActions::enumValue($data['type'])),
                    [...$data, 'purpose' => $purpose ? CertificatePurpose::from($purpose) : null],
                    auth()->user(),
                );

                CertificateActions::issuedNotification($certificate)
                    ->title("{$certificate->type->getLabel()} দেওয়া হয়েছে ({$certificate->certificate_no})")
                    ->send();
            });
    }

    /**
     * The certificates already issued to the student, to view or download again.
     */
    protected function issuedCertificatesAction(): Action
    {
        return Action::make('issuedCertificates')
            ->label('Certificates')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->visible(fn (): bool => ClassTeacherAccess::canSeeCertificatesOf(auth()->user(), $this->getRecord())
                && $this->getRecord()->certificates()->exists())
            ->modalHeading('এই শিক্ষার্থীকে দেওয়া সনদ')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (): View => view('filament.resources.student-profiles.issued-certificates', [
                'certificates' => $this->getRecord()->certificates()->latest('id')->get(),
            ]));
    }
}
