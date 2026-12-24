<?php

namespace App\Filament\Resources\RoutineSets;

use App\Enums\Permissions\RoutinePermission;
use App\Filament\Resources\RoutineSets\Pages\CreateRoutineSet;
use App\Filament\Resources\RoutineSets\Pages\EditRoutineSet;
use App\Filament\Resources\RoutineSets\Pages\ListRoutineSets;
use App\Filament\Resources\RoutineSets\Pages\ManageRoutine;
use App\Filament\Resources\RoutineSets\Pages\RoutineSubstitutesPage;
use App\Filament\Resources\RoutineSets\Schemas\RoutineSetForm;
use App\Filament\Resources\RoutineSets\Tables\RoutineSetsTable;
use App\Models\RoutineSet;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Class routines: viewing needs view_class_routines, anything that changes
 * a routine needs manage_class_routines (the "routine in-charge").
 */
class RoutineSetResource extends Resource
{
    protected static ?string $model = RoutineSet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Academic Structure';

    protected static ?string $navigationLabel = 'Class Routines';

    protected static ?string $modelLabel = 'Class Routine';

    protected static ?string $pluralModelLabel = 'Class Routines';

    protected static ?string $slug = 'class-routines';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can(RoutinePermission::MANAGE_CLASS_ROUTINES->value);
    }

    public static function canViewRoutines(): bool
    {
        return (bool) auth()->user()?->can(RoutinePermission::VIEW_CLASS_ROUTINES->value) || static::canManage();
    }

    /**
     * Viewing actions need the view permission, every other action the manage one.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof UnitEnum ? $action->name : $action;

        $isAllowed = in_array($action, ['viewAny', 'view'], true) ? static::canViewRoutines() : static::canManage();

        return $isAllowed ? Response::allow() : Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return RoutineSetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RoutineSetsTable::configure($table, static::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoutineSets::route('/'),
            'create' => CreateRoutineSet::route('/create'),
            'substitutes' => RoutineSubstitutesPage::route('/substitutes'),
            'edit' => EditRoutineSet::route('/{record}/edit'),
            'routine' => ManageRoutine::route('/{record}/routine'),
        ];
    }
}
