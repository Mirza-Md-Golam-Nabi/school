<?php

namespace App\Filament\Teacher\Resources\FeeStructures;

use App\Enums\Permissions\FeePermission;
use App\Filament\Resources\FeeStructures\Schemas\FeeStructureForm;
use App\Filament\Resources\FeeStructures\Tables\FeeStructuresTable;
use App\Filament\Teacher\Concerns\ScopesToClassTeacherStudents;
use App\Filament\Teacher\Resources\FeeStructures\Pages\CreateFeeStructure;
use App\Filament\Teacher\Resources\FeeStructures\Pages\EditFeeStructure;
use App\Filament\Teacher\Resources\FeeStructures\Pages\ListFeeStructures;
use App\Filament\Teacher\Resources\FeeStructures\Pages\ManageClassFeeStructures;
use App\Models\Classes;
use App\Models\FeeStructure;
use App\Traits\Permissions\HasEntityPermissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The admin's Fee Structures for a class teacher - only the classes they
 * are class teacher of, under the same fee structure permissions.
 */
class FeeStructureResource extends Resource
{
    use HasEntityPermissions;
    use ScopesToClassTeacherStudents;

    protected static ?string $model = FeeStructure::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Fee';

    protected static ?string $navigationLabel = 'Fee Structures';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return static::getViewAnyAuthorizationResponse()->allowed() && static::currentTeacherClassIds() !== [];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('class_id', static::currentTeacherClassIds());
    }

    /**
     * @return array<int, int>
     */
    public static function ownClassIds(): array
    {
        return static::currentTeacherClassIds();
    }

    public static function canGenerateInvoices(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::GENERATE_FEE_INVOICES->value);
    }

    public static function form(Schema $schema): Schema
    {
        return FeeStructureForm::configure(
            $schema,
            fn (): array => Classes::active()->whereIn('id', static::currentTeacherClassIds())->orderBy('order')->pluck('name', 'id')->all(),
        );
    }

    public static function table(Table $table): Table
    {
        return FeeStructuresTable::configure($table, static::canGenerateInvoices());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeeStructures::route('/'),
            'class-fee-structures' => ManageClassFeeStructures::route('/class-structures'),
            'create' => CreateFeeStructure::route('/create'),
            'edit' => EditFeeStructure::route('/{record}/edit'),
        ];
    }
}
