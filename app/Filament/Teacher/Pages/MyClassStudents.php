<?php

namespace App\Filament\Teacher\Pages;

use App\Actions\ResetStudentPasswordAction;
use App\Models\Classes;
use App\Models\StudentProfile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Lists the students of the classes the logged-in teacher is class teacher
 * of, so the class teacher can reset a student's forgotten password.
 */
class MyClassStudents extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.teacher.pages.my-class-students';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?string $navigationLabel = 'আমার ক্লাসের Students';

    protected static ?string $title = 'আমার ক্লাসের Students';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return static::classTeacherClassIds() !== [];
    }

    /**
     * IDs of the classes the logged-in teacher is class teacher of.
     *
     * @return list<int>
     */
    public static function classTeacherClassIds(): array
    {
        $teacherId = Auth::user()?->teacherProfile?->id;

        if (! $teacherId) {
            return [];
        }

        return Classes::query()
            ->where('class_teacher_id', $teacherId)
            ->pluck('id')
            ->all();
    }

    public function table(Table $table): Table
    {
        $classIds = static::classTeacherClassIds();

        return $table
            ->query(
                StudentProfile::query()
                    ->active()
                    ->whereIn('current_class_id', $classIds)
                    ->with(['user', 'class', 'section'])
            )
            ->defaultSort('roll_no')
            ->columns([
                TextColumn::make('student_id_no')
                    ->label('Student ID')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('roll_no')
                    ->label('Roll')
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Name')
                    ->searchable(),

                TextColumn::make('class.display_name')
                    ->label('Class')
                    ->visible(count($classIds) > 1),

                TextColumn::make('section.name')
                    ->label('Section')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('current_class_id')
                    ->label('Class')
                    ->options(fn (): array => Classes::query()->whereIn('id', $classIds)->orderBy('order')->get()->pluck('display_name', 'id')->all())
                    ->visible(count($classIds) > 1),
            ])
            ->recordActions([
                Action::make('resetPassword')
                    ->label('Reset Password')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (StudentProfile $record): string => "{$record->user?->name}-এর Password Reset করবেন?")
                    ->modalDescription('Password ডিফল্ট মানে ফিরিয়ে দেওয়া হবে এবং Recovery PIN মুছে যাবে। Student এরপর ডিফল্ট password দিয়ে login করতে পারবে।')
                    ->action(function (StudentProfile $record): void {
                        abort_unless(in_array($record->current_class_id, static::classTeacherClassIds(), true), 403);

                        app(ResetStudentPasswordAction::class)->handle($record);

                        Notification::make()
                            ->title('Password reset হয়েছে')
                            ->body('Default password: '.ResetStudentPasswordAction::DEFAULT_PASSWORD)
                            ->success()
                            ->send();
                    }),
            ])
            ->searchPlaceholder('Student ID বা নাম')
            ->emptyStateHeading('কোনো student নেই');
    }
}
