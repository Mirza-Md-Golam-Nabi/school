<?php

namespace App\Filament\Resources\SchoolAccounts;

use App\Filament\Resources\SchoolAccounts\Pages\CreateSchoolAccount;
use App\Filament\Resources\SchoolAccounts\Pages\EditSchoolAccount;
use App\Filament\Resources\SchoolAccounts\Pages\ListSchoolAccounts;
use App\Filament\Resources\SchoolAccounts\Schemas\SchoolAccountForm;
use App\Filament\Resources\SchoolAccounts\Tables\SchoolAccountsTable;
use App\Models\SchoolAccount;
use App\Traits\Permissions\HasEntityPermissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SchoolAccountResource extends Resource
{
    use HasEntityPermissions;

    protected static ?string $model = SchoolAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'Fee & Finance';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return SchoolAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SchoolAccountsTable::configure($table);
    }

    /**
     * On top of the delete permission, a record that money has moved through
     * cannot be deleted. Bulk delete checks this per record too
     * (authorizeIndividualRecords()), and shows the reason for the ones left.
     */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        $response = static::entityPermissionResponse('delete');

        if ($response->denied()) {
            return $response;
        }

        /** @var SchoolAccount $record */
        return $record->hasLedgerHistory()
            ? Response::deny('এই account-এ লেনদেন আছে, তাই delete করা যাবে না - delete করলে এর সব হিসাব মুছে যেত।')
            : Response::allow();
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchoolAccounts::route('/'),
            'create' => CreateSchoolAccount::route('/create'),
            'edit' => EditSchoolAccount::route('/{record}/edit'),
        ];
    }
}
