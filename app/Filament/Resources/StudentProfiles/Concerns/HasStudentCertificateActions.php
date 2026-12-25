<?php

namespace App\Filament\Resources\StudentProfiles\Concerns;

use App\Actions\StudentCertificates\IssueStudentCertificateAction;
use App\Actions\StudentCertificates\IssueTestimonialAction;
use App\Enums\CertificatePurpose;
use App\Enums\StudentCertificateType;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Filament\Resources\StudentCertificates\Schemas\TestimonialForm;
use App\Models\StudentCertificate;
use App\Support\CertificateSettings;
use App\Support\ClassTeacherAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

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
                CertificateActions::duesWarning(CertificateSettings::blocksOnDues() ? 'পরিশোধ না হলে দেওয়া যাবে না।' : 'তবুও দেওয়া যাবে।'),
                Select::make('type')
                    ->label('কোন কাগজ')
                    ->options(StudentCertificateType::class)
                    ->default(StudentCertificateType::Studentship->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                ...$this->studentshipFields(),
                ...$this->testimonialFields(),
                DatePicker::make('issue_date')
                    ->label('দেওয়ার তারিখ')
                    ->default(today())
                    ->required(),
            ])
            ->action(function (Action $action, array $data): void {
                $issue = fn (): StudentCertificate => CertificateActions::enumValue($data['type']) === StudentCertificateType::Testimonial->value
                    ? app(IssueTestimonialAction::class)->handle($this->getRecord(), TestimonialForm::dataFrom($data), auth()->user())
                    : app(IssueStudentCertificateAction::class)->handle($this->getRecord(), [
                        ...$data,
                        'purpose' => filled($data['purpose'] ?? null) ? CertificatePurpose::from(CertificateActions::enumValue($data['purpose'])) : null,
                    ], auth()->user());

                try {
                    $certificate = $issue();
                } catch (ValidationException $exception) {
                    // The action's own rules (already issued, not passed...) belong to no form field.
                    Notification::make()->title($exception->getMessage())->danger()->send();

                    $action->halt();
                }

                CertificateActions::issuedNotification($certificate)
                    ->title("{$certificate->type->getLabel()} দেওয়া হয়েছে ({$certificate->certificate_no})")
                    ->send();
            });
    }

    /**
     * @return array<int, Component>
     */
    private function studentshipFields(): array
    {
        $isStudentship = fn (Get $get): bool => CertificateActions::enumValue($get('type')) === StudentCertificateType::Studentship->value;

        return [
            Select::make('purpose')
                ->label('কী কাজে লাগবে')
                ->options(CertificatePurpose::class)
                ->placeholder('উল্লেখ থাকবে না')
                ->live()
                ->visible($isStudentship),
            TextInput::make('purpose_note')
                ->label('কাজটি লিখুন')
                ->helperText('যেমন লিখবেন তেমনই ছাপা হবে।')
                ->maxLength(150)
                ->required()
                ->visible(fn (Get $get): bool => $isStudentship($get)
                    && CertificateActions::enumValue($get('purpose')) === CertificatePurpose::Other->value),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private function testimonialFields(): array
    {
        return [
            Group::make(fn (): array => TestimonialForm::components($this->getRecord()))
                ->visible(fn (Get $get): bool => CertificateActions::enumValue($get('type')) === StudentCertificateType::Testimonial->value),
        ];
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
