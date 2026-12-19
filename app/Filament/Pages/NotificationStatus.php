<?php

namespace App\Filament\Pages;

use App\Enums\Permissions\CommunicationPermission;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Models\Classes;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Which teachers and students have turned on push notifications on at least
 * one device, so the school can remind those who have not. Admin and
 * super-admin always see it; staff need the "create_notices" permission.
 */
class NotificationStatus extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.notification-status';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $navigationLabel = 'Notification Status';

    protected static ?string $title = 'Notification Status';

    protected static ?string $slug = 'notification-status';

    protected static ?int $navigationSort = 80;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->isAdmin() || $user->isSuperAdmin() || $user->can(CommunicationPermission::CREATE_NOTICES->value);
    }

    public function getSubheading(): string
    {
        return collect([UserType::Teacher, UserType::Student])
            ->map(function (UserType $type): string {
                $users = static::recipientsQuery()->where('user_type', $type);

                return sprintf(
                    '%ss: %d of %d on',
                    $type->getLabel(),
                    $users->clone()->has('pushSubscriptions')->count(),
                    $users->count(),
                );
            })
            ->implode(' · ');
    }

    /**
     * Teachers and current students who can log in.
     *
     * @return Builder<User>
     */
    protected static function recipientsQuery(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query
                ->where('user_type', UserType::Teacher)
                ->orWhere(fn (Builder $query): Builder => $query
                    ->where('user_type', UserType::Student)
                    ->whereHas('studentProfile', fn (Builder $student): Builder => $student->where('status', StudentStatus::Active))));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                static::recipientsQuery()
                    ->with(['studentProfile.class', 'studentProfile.section'])
                    ->withCount('pushSubscriptions')
            )
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('user_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (UserType $state): string => $state->getLabel())
                    ->color(fn (UserType $state): string => $state === UserType::Teacher ? 'success' : 'info'),

                TextColumn::make('studentProfile.student_id_no')
                    ->label('Student ID')
                    ->searchable()
                    ->placeholder('-'),

                TextColumn::make('class')
                    ->label('Class')
                    ->state(fn (User $record): ?string => collect([
                        $record->studentProfile?->class?->display_name,
                        $record->studentProfile?->section?->name,
                    ])->filter()->implode(' - ') ?: null)
                    ->placeholder('-'),

                TextColumn::make('studentProfile.roll_no')
                    ->label('Roll')
                    ->placeholder('-'),

                TextColumn::make('contact_phone')
                    ->label('Phone')
                    ->state(fn (User $record): ?string => $record->studentProfile?->guardian_phone ?: $record->phone)
                    ->placeholder('-'),

                TextColumn::make('notification_status')
                    ->label('Notifications')
                    ->badge()
                    ->state(fn (User $record): string => $record->push_subscriptions_count > 0 ? 'On' : 'Off')
                    ->color(fn (string $state): string => $state === 'On' ? 'success' : 'danger'),

                TextColumn::make('push_subscriptions_count')
                    ->label('Devices')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('notifications')
                    ->label('Notifications')
                    ->placeholder('All')
                    ->trueLabel('On')
                    ->falseLabel('Off')
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->has('pushSubscriptions'),
                        false: fn (Builder $query): Builder => $query->doesntHave('pushSubscriptions'),
                        blank: fn (Builder $query): Builder => $query,
                    ),

                SelectFilter::make('user_type')
                    ->label('Type')
                    ->options([
                        UserType::Teacher->value => UserType::Teacher->getLabel(),
                        UserType::Student->value => UserType::Student->getLabel(),
                    ]),

                SelectFilter::make('class_id')
                    ->label('Class')
                    ->options(fn (): array => Classes::query()->orderBy('order')->get()->pluck('display_name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, string $classId): Builder => $query->whereHas(
                            'studentProfile',
                            fn (Builder $student): Builder => $student->where('current_class_id', $classId),
                        ),
                    )),
            ], layout: FiltersLayout::AboveContent)
            ->emptyStateHeading('Nobody found')
            ->emptyStateDescription('No teacher or student matches these filters.');
    }
}
