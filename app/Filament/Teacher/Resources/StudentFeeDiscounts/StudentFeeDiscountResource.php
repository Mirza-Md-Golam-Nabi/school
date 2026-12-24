<?php

namespace App\Filament\Teacher\Resources\StudentFeeDiscounts;

use App\Filament\Resources\StudentFeeDiscounts\Schemas\StudentFeeDiscountForm;
use App\Filament\Resources\StudentFeeDiscounts\Tables\StudentFeeDiscountsTable;
use App\Filament\Teacher\Concerns\ScopesToClassTeacherStudents;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages\CreateStudentFeeDiscount;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages\EditStudentFeeDiscount;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages\ListStudentFeeDiscounts;
use App\Filament\Teacher\Resources\StudentFeeDiscounts\Pages\ManageClassStudentFeeDiscounts;
use App\Models\StudentFeeDiscount;
use App\Models\StudentProfile;
use App\Traits\Permissions\HasEntityPermissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The admin's Student Discounts for a class teacher - only the students of
 * the classes they are class teacher of, under the same permissions.
 */
class StudentFeeDiscountResource extends Resource
{
    use HasEntityPermissions;
    use ScopesToClassTeacherStudents;

    protected static ?string $model = StudentFeeDiscount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Fee';

    protected static ?string $navigationLabel = 'Student Discounts';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        return static::getViewAnyAuthorizationResponse()->allowed() && static::currentTeacherClassIds() !== [];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('student', fn (Builder $query) => $query->whereIn('current_class_id', static::currentTeacherClassIds()));
    }

    /**
     * @return array<int, int>
     */
    public static function ownClassIds(): array
    {
        return static::currentTeacherClassIds();
    }

    public static function isOwnStudent(mixed $studentId): bool
    {
        return filled($studentId) && StudentProfile::query()
            ->whereKey($studentId)
            ->whereIn('current_class_id', static::currentTeacherClassIds())
            ->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return StudentFeeDiscountForm::configure($schema, fn (): array => static::currentTeacherClassIds());
    }

    public static function table(Table $table): Table
    {
        return StudentFeeDiscountsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudentFeeDiscounts::route('/'),
            'class-discounts' => ManageClassStudentFeeDiscounts::route('/class-discounts'),
            'create' => CreateStudentFeeDiscount::route('/create'),
            'edit' => EditStudentFeeDiscount::route('/{record}/edit'),
        ];
    }
}
