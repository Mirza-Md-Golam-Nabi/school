<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Actions\Routine\SyncRoutineInchargesAction;
use App\Enums\Permissions\RoutinePermission;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Models\TeacherProfile;
use App\Support\Routine\RoutineCellOptions;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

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
     * Show the routine in-charges as badges on the page itself, for those who assign them.
     */
    public function getSubheading(): ?Htmlable
    {
        if (! static::canAssignIncharges()) {
            return null;
        }

        return new HtmlString(view('filament.shared.routine-incharge-badges', ['names' => static::inchargeNames()])->render());
    }

    /**
     * The cross on a badge: take the routine work back from that one teacher.
     */
    public function removeRoutineInchargeAction(): Action
    {
        return Action::make('removeRoutineIncharge')
            ->color('danger')
            ->visible(fn (): bool => static::canAssignIncharges())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Remove '.(static::inchargeNames()->get((int) ($arguments['teacherId'] ?? 0)) ?? 'teacher').' from Routine In-charges?')
            ->modalDescription('এই শিক্ষক Teacher Panel থেকে আর ক্লাস রুটিন তৈরি, বদল বা প্রকাশ করতে পারবেন না।')
            ->modalSubmitActionLabel('Remove')
            ->action(function (array $arguments): void {
                app(SyncRoutineInchargesAction::class)->remove((int) ($arguments['teacherId'] ?? 0));

                Notification::make()->title('Routine in-charge removed')->success()->send();
            });
    }

    /**
     * @return Collection<int, string> names keyed by teacher id, in name order
     */
    protected static function inchargeNames(): Collection
    {
        return app(SyncRoutineInchargesAction::class)->current()
            ->mapWithKeys(fn (TeacherProfile $teacher): array => [$teacher->id => $teacher->user?->name ?? "Teacher #{$teacher->id}"])
            ->sort();
    }

    protected static function canAssignIncharges(): bool
    {
        return (bool) auth()->user()?->can(RoutinePermission::ASSIGN_ROUTINE_INCHARGES->value);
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
            ->visible(fn (): bool => static::canAssignIncharges())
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
                    ->options(fn (): array => RoutineCellOptions::activeTeacherLabels()->all()),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data): void {
                app(SyncRoutineInchargesAction::class)->handle($data['teacher_ids'] ?? []);

                Notification::make()->title('Routine in-charges saved')->success()->send();
            });
    }
}
