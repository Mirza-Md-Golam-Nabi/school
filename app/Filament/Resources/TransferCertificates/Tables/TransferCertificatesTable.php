<?php

namespace App\Filament\Resources\TransferCertificates\Tables;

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
                ActionGroup::make([
                    Action::make('download')
                        ->label('বাংলা')
                        ->url(fn (TransferCertificate $record): string => route('transfer-certificates.download', $record))
                        ->openUrlInNewTab(),
                    Action::make('downloadEn')
                        ->label('English')
                        ->url(fn (TransferCertificate $record): string => route('transfer-certificates.download', ['transferCertificate' => $record, 'lang' => 'en']))
                        ->openUrlInNewTab(),
                ])
                    ->label('Download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->iconButton()
                    ->tooltip('Download PDF'),
                self::cancelAction(),
            ]);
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
