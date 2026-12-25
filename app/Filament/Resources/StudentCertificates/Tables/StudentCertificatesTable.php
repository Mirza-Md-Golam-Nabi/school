<?php

namespace App\Filament\Resources\StudentCertificates\Tables;

use App\Enums\CertificateStatus;
use App\Enums\StudentCertificateType;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Filament\Resources\StudentCertificates\StudentCertificateResource;
use App\Models\Classes;
use App\Models\StudentCertificate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentCertificatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['class', 'issuedBy']))
            ->defaultSort('id', 'desc')
            ->recordUrl(null)
            ->columns([
                TextColumn::make('certificate_no')
                    ->label('No.')
                    ->searchable()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('student_name')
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
                TextColumn::make('issuedBy.name')
                    ->label('Issued By')
                    ->placeholder('-')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES])
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('type')->options(StudentCertificateType::class),
                SelectFilter::make('status')->options(CertificateStatus::class),
                SelectFilter::make('class_id')
                    ->label('Class')
                    ->options(fn (): array => Classes::query()->orderBy('order')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                CertificateActions::pdfGroup('PDF', 'Certificate')
                    ->iconButton()
                    ->tooltip('View / Download'),
                self::cancelAction(),
            ]);
    }

    private static function cancelAction(): Action
    {
        return CertificateActions::cancel(
            'cancelCertificate',
            fn (StudentCertificate $certificate): bool => StudentCertificateResource::canCancel($certificate),
            function (StudentCertificate $certificate, string $reason): void {
                $certificate->cancel($reason, auth()->user());

                Notification::make()->title("{$certificate->certificate_no} বাতিল হয়েছে")->success()->send();
            },
        )
            ->label('Cancel')
            ->modalHeading('Cancel Certificate')
            ->modalDescription('বাতিল হলে QR যাচাই পেজে "বাতিল" দেখাবে। শিক্ষার্থীর কোনো তথ্য বা লগইন বদলাবে না।');
    }
}
