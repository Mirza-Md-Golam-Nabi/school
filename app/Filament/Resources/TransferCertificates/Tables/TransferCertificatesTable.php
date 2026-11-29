<?php

namespace App\Filament\Resources\TransferCertificates\Tables;

use App\Actions\TransferCertificates\BuildTransferCertificatePdfAction;
use App\Actions\TransferCertificates\CancelTransferCertificateAction;
use App\Enums\TransferCertificateReason;
use App\Enums\TransferCertificateStatus;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Filament\Resources\TransferCertificates\TransferCertificateResource;
use App\Models\TransferCertificate;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TransferCertificatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['student.user', 'class']))
            ->defaultSort('id', 'desc')
            ->recordUrl(null)
            ->columns([
                TextColumn::make('tc_no')
                    ->label('TC No.')
                    ->searchable()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('student.user.name')
                    ->label('Student')
                    ->searchable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('class.display_name')
                    ->label('Class')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('issue_date')
                    ->date()
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('reason')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES])
                    ->toggleable(),
                TextColumn::make('dues_amount')
                    ->label('Dues at Issue')
                    ->money('BDT')
                    ->color(fn (TransferCertificate $record): string => (float) $record->dues_amount > 0 ? 'danger' : 'gray')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('status')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->options(TransferCertificateStatus::class),
                SelectFilter::make('reason')->options(TransferCertificateReason::class),
            ])
            ->recordActions([
                self::pdfActionGroup()
                    ->iconButton()
                    ->tooltip('View / Download TC'),
                self::cancelAction(),
            ]);
    }

    /**
     * One "TC" menu with View and Download for each language: View opens the
     * PDF in a new tab, Download saves it as a file. Shared with the student
     * profile page, which passes how to find its certificate.
     */
    public static function pdfActionGroup(?\Closure $resolveCertificate = null): ActionGroup
    {
        $resolve = $resolveCertificate ?? fn (TransferCertificate $record): TransferCertificate => $record;

        $languageGroup = fn (string $language): ActionGroup => ActionGroup::make([
            self::pdfAction($resolve, $language, download: false),
            self::pdfAction($resolve, $language, download: true),
        ])->dropdown(false);

        return ActionGroup::make([
            $languageGroup('bn'),
            $languageGroup('en'),
        ])
            ->label('TC')
            ->icon('heroicon-o-document-arrow-down')
            ->color('gray')
            ->button();
    }

    private static function pdfAction(\Closure $resolve, string $language, bool $download): Action
    {
        $languageName = BuildTransferCertificatePdfAction::LANGUAGES[$language];

        return Action::make(($download ? 'downloadTc' : 'viewTc').ucfirst($language))
            ->label(($download ? 'Download' : 'View')." ({$languageName})")
            ->icon($download ? 'heroicon-o-arrow-down-tray' : 'heroicon-o-eye')
            ->url(function (Action $action) use ($resolve, $language, $download): ?string {
                $certificate = $action->evaluate($resolve);

                if (! $certificate instanceof TransferCertificate) {
                    return null;
                }

                return route('transfer-certificates.download', array_filter([
                    'transferCertificate' => $certificate,
                    'lang' => $language,
                    'download' => $download ? 1 : null,
                ]));
            })
            ->openUrlInNewTab(! $download);
    }

    /**
     * Shared with the student profile page.
     */
    public static function cancelAction(?\Closure $resolveCertificate = null): Action
    {
        $resolve = $resolveCertificate ?? fn (TransferCertificate $record): TransferCertificate => $record;

        return Action::make('cancelTc')
            ->label('Cancel TC')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Cancel Transfer Certificate')
            ->modalDescription('TC বাতিল হলে যাচাই পেজে "বাতিল" দেখাবে, আর শিক্ষার্থী আগের অবস্থায় ফিরে যাবে ও আবার লগইন করতে পারবে।')
            ->visible(function (Action $action) use ($resolve): bool {
                $certificate = $action->evaluate($resolve);

                return $certificate instanceof TransferCertificate && TransferCertificateResource::canCancel($certificate);
            })
            ->schema([
                Textarea::make('cancel_reason')
                    ->label('বাতিলের কারণ')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (Action $action, array $data) use ($resolve): void {
                app(CancelTransferCertificateAction::class)->handle($action->evaluate($resolve), $data['cancel_reason'], auth()->user());

                Notification::make()->title('TC বাতিল হয়েছে')->success()->send();
            });
    }
}
