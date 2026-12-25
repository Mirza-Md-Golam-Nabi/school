<?php

namespace App\Filament\Resources\StudentCertificates\Actions;

use App\Actions\BuildStudentFeeSummaryAction;
use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\TransferCertificate;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;

/**
 * The print and cancel buttons shared by transfer certificates and student
 * certificates, on their lists and on the student's profile page.
 */
class CertificateActions
{
    /**
     * One menu with View and Download for each language: View opens the PDF
     * in a new tab, Download saves it as a file.
     *
     * @param  string  $suffix  tells the actions' names apart, e.g. "Tc"
     * @param  Closure|null  $resolveCertificate  finds the certificate where the record is not one
     */
    public static function pdfGroup(string $label, string $suffix, ?Closure $resolveCertificate = null): ActionGroup
    {
        $resolve = $resolveCertificate ?? self::recordItself();

        return ActionGroup::make(
            collect(array_keys(BuildStudentCertificatePdfAction::LANGUAGES))
                ->map(fn (string $language): ActionGroup => ActionGroup::make([
                    self::pdf($resolve, $suffix, $language, download: false),
                    self::pdf($resolve, $suffix, $language, download: true),
                ])->dropdown(false))
                ->all(),
        )
            ->label($label)
            ->icon('heroicon-o-document-arrow-down')
            ->color('gray')
            ->button();
    }

    private static function pdf(Closure $resolve, string $suffix, string $language, bool $download): Action
    {
        return Action::make(($download ? 'download' : 'view').$suffix.ucfirst($language))
            ->label(($download ? 'Download' : 'View').' ('.BuildStudentCertificatePdfAction::LANGUAGES[$language].')')
            ->icon($download ? 'heroicon-o-arrow-down-tray' : 'heroicon-o-eye')
            ->url(function (Action $action) use ($resolve, $language, $download): ?string {
                $certificate = $action->evaluate($resolve);

                return $certificate ? self::pdfUrl($certificate, $language, $download) : null;
            })
            ->openUrlInNewTab(! $download);
    }

    public static function pdfUrl(TransferCertificate|StudentCertificate $certificate, string $language, bool $download = false): string
    {
        [$route, $parameter] = $certificate instanceof TransferCertificate
            ? ['transfer-certificates.download', 'transferCertificate']
            : ['student-certificates.download', 'studentCertificate'];

        return route($route, array_filter([
            $parameter => $certificate,
            'lang' => $language,
            'download' => $download ? 1 : null,
        ]));
    }

    /**
     * Tells that a certificate was issued, with a View link for each language.
     */
    public static function issuedNotification(TransferCertificate|StudentCertificate $certificate): Notification
    {
        return Notification::make()
            ->success()
            ->actions(collect(BuildStudentCertificatePdfAction::LANGUAGES)
                ->map(fn (string $name, string $language): Action => Action::make('view'.ucfirst($language))
                    ->label("View ({$name})")
                    ->url(self::pdfUrl($certificate, $language))
                    ->openUrlInNewTab())
                ->values()
                ->all());
    }

    /**
     * @param  Closure(TransferCertificate|StudentCertificate): bool  $canCancel
     * @param  Closure(TransferCertificate|StudentCertificate, string): void  $cancelUsing
     */
    public static function cancel(string $name, Closure $canCancel, Closure $cancelUsing, ?Closure $resolveCertificate = null): Action
    {
        $resolve = $resolveCertificate ?? self::recordItself();

        return Action::make($name)
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(function (Action $action) use ($resolve, $canCancel): bool {
                $certificate = $action->evaluate($resolve);

                return $certificate !== null && $canCancel($certificate);
            })
            ->schema([
                Textarea::make('cancel_reason')
                    ->label('বাতিলের কারণ')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(fn (Action $action, array $data) => $cancelUsing($action->evaluate($resolve), $data['cancel_reason']));
    }

    /**
     * The red "unpaid fees" line on an issue form; hidden when nothing is due.
     */
    public static function duesWarning(string $consequence): TextEntry
    {
        return TextEntry::make('dues_warning')
            ->hiddenLabel()
            ->state(function (StudentProfile $record) use ($consequence): ?string {
                $due = app(BuildStudentFeeSummaryAction::class)->handle($record)['totalDue'];

                return $due > 0 ? 'বকেয়া ফি '.number_format($due, 2).' টাকা - '.$consequence : null;
            })
            ->color('danger')
            ->icon('heroicon-o-exclamation-triangle')
            ->visible(fn (TextEntry $component): bool => filled($component->getState()));
    }

    /**
     * An enum-bound Select can hand back the enum itself or its string value.
     */
    public static function enumValue(mixed $state): ?string
    {
        return $state instanceof BackedEnum ? (string) $state->value : $state;
    }

    private static function recordItself(): Closure
    {
        return fn (TransferCertificate|StudentCertificate $record): TransferCertificate|StudentCertificate => $record;
    }
}
