<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Actions\Routine\SyncRoutineInchargesAction;
use App\Enums\EmploymentStatus;
use App\Enums\Permissions\RoutinePermission;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Models\TeacherProfile;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRoutineSets extends ListRecords
{
    protected static string $resource = RoutineSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            static::routineInchargesAction(),
            CreateAction::make()->label('New Routine'),
        ];
    }

    /**
     * Choose the teachers who may build routines (the "routine in-charges").
     */
    public static function routineInchargesAction(): Action
    {
        return Action::make('routineIncharges')
            ->label('Routine In-charges')
            ->icon('heroicon-o-user-group')
            ->color('gray')
            ->visible(fn (): bool => (bool) auth()->user()?->can(RoutinePermission::ASSIGN_ROUTINE_INCHARGES->value))
            ->modalHeading('Routine In-charges')
            ->modalDescription('এখানে বাছাই করা শিক্ষকরা Teacher Panel থেকে ক্লাস রুটিন তৈরি, বদল ও প্রকাশ করতে পারবেন।')
            ->fillForm(fn (): array => [
                'teacher_ids' => app(SyncRoutineInchargesAction::class)->current()->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
            ])
            ->schema([
                Select::make('teacher_ids')
                    ->label('Teachers')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => TeacherProfile::query()
                        ->where('status', EmploymentStatus::Active)
                        ->with('user')
                        ->get()
                        ->sortBy(fn (TeacherProfile $teacher): string => (string) $teacher->user?->name)
                        ->mapWithKeys(fn (TeacherProfile $teacher): array => [$teacher->id => $teacher->user?->name ?? "Teacher #{$teacher->id}"])
                        ->all()),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data): void {
                app(SyncRoutineInchargesAction::class)->handle($data['teacher_ids'] ?? []);

                Notification::make()->title('Routine in-charges saved')->success()->send();
            });
    }
}
