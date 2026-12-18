<?php

namespace App\Filament\Resources\ResultPublishSchedules;

use App\Filament\Resources\ResultPublishSchedules\Pages\CreateResultPublishSchedule;
use App\Filament\Resources\ResultPublishSchedules\Pages\EditResultPublishSchedule;
use App\Filament\Resources\ResultPublishSchedules\Pages\ListResultPublishSchedules;
use App\Filament\Resources\ResultPublishSchedules\Schemas\ResultPublishScheduleForm;
use App\Filament\Resources\ResultPublishSchedules\Tables\ResultPublishSchedulesTable;
use App\Models\ResultPublishSchedule;
use App\Traits\Permissions\HasAcademicPermissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The common result publish time of an exam type and session - every
 * class's exam of it publishes then on its own (PublishScheduledExamResultsAction).
 */
class ResultPublishScheduleResource extends Resource
{
    use HasAcademicPermissions;

    protected static ?string $model = ResultPublishSchedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Academic Structure';

    protected static ?string $navigationLabel = 'Result Publish Schedule';

    protected static ?string $modelLabel = 'Result Publish Schedule';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return ResultPublishScheduleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ResultPublishSchedulesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResultPublishSchedules::route('/'),
            'create' => CreateResultPublishSchedule::route('/create'),
            'edit' => EditResultPublishSchedule::route('/{record}/edit'),
        ];
    }
}
