<?php

namespace App\Filament\Teacher\Pages;

use App\Actions\ResetStudentPasswordAction;
use App\Enums\StudentStatus;
use App\Filament\Resources\StudentProfiles\Actions\DownloadStudentListAction;
use App\Filament\Resources\StudentProfiles\Actions\DownloadStudentProfileAction;
use App\Filament\Resources\StudentProfiles\Concerns\HasStudentCredentialsModal;
use App\Filament\Resources\StudentProfiles\Concerns\HasStudentImportActions;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Support\ClassTeacherAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Lists the students of the classes the logged-in teacher is class teacher
 * of. The class teacher can reset a student's forgotten password, and - when
 * the admin keeps it switched on for that class - add new students and edit
 * a student's details (status included, Student ID excluded). Like the
 * admin, the class teacher can view a student's profile, download it or the
 * class's Student List as a PDF, and download the class's students file
 * (Excel) - uploading it back only where editing is switched on.
 */
class MyClassStudents extends Page implements HasTable
{
    use HasStudentCredentialsModal;
    use HasStudentImportActions;
    use InteractsWithTable;

    protected string $view = 'filament.teacher.pages.my-class-students';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('My Class Students');
    }

    public function getTitle(): string|Htmlable
    {
        return __('My Class Students');
    }

    public static function canAccess(): bool
    {
        return static::classTeacherClassIds() !== [];
    }

    public function mount(): void
    {
        $credentials = session()->pull('generated_student_credentials');

        if ($credentials) {
            // Actions aren't cached yet during mount(), so mountAction() here would
            // silently no-op - the page view mounts defaultAction via wire:init.
            $this->defaultAction = 'studentCredentials';
            $this->defaultActionArguments = $credentials;
        }
    }

    /**
     * IDs of the classes the logged-in teacher is class teacher of.
     *
     * @return list<int>
     */
    public static function classTeacherClassIds(): array
    {
        return static::classTeacherClassIdsWhere();
    }

    /**
     * Class-teacher classes where the admin lets the class teacher add new students.
     *
     * @return list<int>
     */
    public static function classIdsWhereStudentsCanBeCreated(): array
    {
        return static::classTeacherClassIdsWhere('class_teacher_can_create_students');
    }

    /**
     * Class-teacher classes where the admin lets the class teacher edit students.
     *
     * @return list<int>
     */
    public static function classIdsWhereStudentsCanBeEdited(): array
    {
        return static::classTeacherClassIdsWhere('class_teacher_can_edit_students');
    }

    /**
     * @return list<int>
     */
    private static function classTeacherClassIdsWhere(?string $permissionColumn = null): array
    {
        return ClassTeacherAccess::classIds(Auth::user(), $permissionColumn);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createStudent')
                ->label(__('New Student'))
                ->icon(Heroicon::OutlinedPlus)
                ->url(fn (): string => StudentProfileResource::getUrl('create', array_filter([
                    'classId' => $this->tableFilters['current_class_id']['value'] ?? null,
                ])))
                ->visible(fn (): bool => StudentProfileResource::canCreate()),

            $this->studentUpdateActionGroup($this->onlyClassId()),

            DownloadStudentListAction::make()
                ->forClass(fn (): ?int => $this->onlyClassId())
                ->classOptions(fn (): array => $this->studentClassOptions()),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function studentClassOptions(): array
    {
        return Classes::query()
            ->whereIn('id', static::classTeacherClassIds())
            ->orderBy('order')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return list<int>
     */
    protected function studentUpdatableClassIds(): array
    {
        return static::classIdsWhereStudentsCanBeEdited();
    }

    /**
     * A teacher of just one class never has to pick the class in the download dialogs.
     */
    private function onlyClassId(): ?int
    {
        $classIds = static::classTeacherClassIds();

        return count($classIds) === 1 ? $classIds[0] : null;
    }

    public function table(Table $table): Table
    {
        $classIds = static::classTeacherClassIds();

        return $table
            ->query(
                StudentProfile::query()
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

                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('current_class_id')
                    ->label('Class')
                    ->options(fn (): array => Classes::query()->whereIn('id', $classIds)->orderBy('order')->get()->pluck('display_name', 'id')->all())
                    ->visible(count($classIds) > 1),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options(StudentStatus::class)
                    ->default(StudentStatus::Active->value),
            ])
            ->recordActions([
                Action::make('edit')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (StudentProfile $record): string => StudentProfileResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn (StudentProfile $record): bool => StudentProfileResource::canEdit($record)),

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

                ActionGroup::make([
                    Action::make('view')
                        ->label('View')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('gray')
                        ->url(fn (StudentProfile $record): string => StudentProfileResource::getUrl('view', ['record' => $record])),

                    DownloadStudentProfileAction::make(),
                ]),
            ])
            ->searchPlaceholder('Student ID বা নাম')
            ->emptyStateHeading('কোনো student নেই');
    }
}
