<?php

namespace App\Filament\Resources\TransferCertificates\Tables;

use App\Actions\TransferCertificates\CancelTransferCertificateAction;
use App\Enums\CertificateStatus;
use App\Enums\TransferCertificateReason;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Filament\Resources\TransferCertificates\TransferCertificateResource;
use App\Models\TransferCertificate;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
                SelectFilter::make('status')->options(CertificateStatus::class),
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
     * The "TC" print menu, shared with the student profile page, which passes
     * how to find its certificate.
     */
    public static function pdfActionGroup(?\Closure $resolveCertificate = null): ActionGroup
    {
        return CertificateActions::pdfGroup('TC', 'Tc', $resolveCertificate);
    }

    /**
     * Shared with the student profile page.
     */
    public static function cancelAction(?\Closure $resolveCertificate = null): Action
    {
        return CertificateActions::cancel(
            'cancelTc',
            fn (TransferCertificate $certificate): bool => TransferCertificateResource::canCancel($certificate),
            function (TransferCertificate $certificate, string $reason): void {
                app(CancelTransferCertificateAction::class)->handle($certificate, $reason, auth()->user());

                Notification::make()->title('TC বাতিল হয়েছে')->success()->send();
            },
            $resolveCertificate,
        )
            ->label('Cancel TC')
            ->modalHeading('Cancel Transfer Certificate')
            ->modalDescription('TC বাতিল হলে যাচাই পেজে "বাতিল" দেখাবে, আর শিক্ষার্থী আগের অবস্থায় ফিরে যাবে ও আবার লগইন করতে পারবে।');
    }
}
