<?php

namespace App\Filament\Resources\TransferCertificates;

use App\Enums\Permissions\DocumentPermission;
use App\Filament\Resources\TransferCertificates\Pages\ListTransferCertificates;
use App\Filament\Resources\TransferCertificates\Tables\TransferCertificatesTable;
use App\Models\TransferCertificate;
use App\Traits\Permissions\HasEntityPermissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Every transfer certificate issued, for reprinting and cancelling. A TC is
 * issued from the student's profile page, never created here, and never
 * deleted - a mistake is cancelled so the verification page can say so.
 */
class TransferCertificateResource extends Resource
{
    use HasEntityPermissions;

    protected static ?string $model = TransferCertificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Document Management';

    protected static ?string $navigationLabel = 'Transfer Certificates';

    public static function table(Table $table): Table
    {
        return TransferCertificatesTable::configure($table);
    }

    public static function canIssue(): bool
    {
        return (bool) auth()->user()?->can(DocumentPermission::ISSUE_TRANSFER_CERTIFICATES->value);
    }

    public static function canCancel(TransferCertificate $certificate): bool
    {
        return $certificate->isIssued()
            && (bool) auth()->user()?->can(DocumentPermission::CANCEL_TRANSFER_CERTIFICATES->value);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransferCertificates::route('/'),
        ];
    }
}
