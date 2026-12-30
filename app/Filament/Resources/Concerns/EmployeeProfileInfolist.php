<?php

namespace App\Filament\Resources\Concerns;

use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;

/**
 * The parts of a teacher's and a staff member's profile view that are the same.
 */
class EmployeeProfileInfolist
{
    /**
     * The coloured card on top: photo, name, ID number, designation and status.
     *
     * @param  array<int, string>  $lineAttributes  shown under the ID number
     * @param  array<int, string>  $badgeAttributes
     */
    public static function header(string $idLabel, array $lineAttributes = [], array $badgeAttributes = ['designation']): ViewEntry
    {
        return ViewEntry::make('profile_header')
            ->hiddenLabel()
            ->view('filament.shared.profile-header')
            ->viewData(fn (TeacherProfile|StaffProfile $record): array => [
                'colorKey' => $record->id,
                'photoUrl' => $record->user?->getFilamentAvatarUrl(),
                'name' => $record->user?->name ?? 'Unknown',
                'lines' => ["{$idLabel}: {$record->idCardNumber()}", ...array_values($record->only($lineAttributes))],
                'badges' => array_values($record->only($badgeAttributes)),
                'status' => $record->status,
            ]);
    }

    /**
     * @param  array<int, Component>  $professionalEntries
     * @param  array<int, Tab>  $extraTabs
     */
    public static function tabs(array $professionalEntries, array $extraTabs = []): Tabs
    {
        return Tabs::make('Profile')
            ->columnSpanFull()
            ->extraAttributes(['class' => 'fi-teacher-profile-tabs'])
            ->tabs([
                static::tab('Basic Info', Heroicon::OutlinedUser, static::basicInfoSchema()),
                static::tab('Professional Info', Heroicon::OutlinedBriefcase, [
                    Section::make('Professional')
                        ->schema($professionalEntries)
                        ->columns(3),
                ]),
                ...$extraTabs,
            ]);
    }

    /**
     * @param  array<int, Component>  $schema
     */
    public static function tab(string $label, Heroicon $icon, array $schema): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->extraAttributes(['class' => 'text-xs sm:text-sm'])
            ->schema($schema);
    }

    /**
     * @param  array<int, string>  $attributes  further one-word text attributes
     * @return array<int, Component>
     */
    public static function professionalEntries(array $attributes = []): array
    {
        return [
            TextEntry::make('designation')->label('Designation')->placeholder('-'),
            ...array_map(
                fn (string $attribute): TextEntry => TextEntry::make($attribute)->label(ucfirst($attribute))->placeholder('-'),
                $attributes,
            ),
            TextEntry::make('joining_date')->label('Joining Date')->date('d M Y')->placeholder('-'),
            TextEntry::make('status')->label('Status')->badge(),
        ];
    }

    /**
     * What only the office sees, not the person on their own profile page.
     *
     * @return array<int, Component>
     */
    public static function officeEntries(string $signatureAttribute): array
    {
        return [
            TextEntry::make('card_number')
                ->label('Card Number')
                ->state(fn (TeacherProfile|StaffProfile $record): ?string => $record->cardNumber())
                ->placeholder('-'),
            TextEntry::make('defaultSchoolAccount.name')->label('Default Salary Account')->placeholder('-'),
            ImageEntry::make($signatureAttribute)
                ->label('Signature')
                ->disk('public')
                ->visibility('public')
                ->imageHeight(48)
                ->placeholder('-'),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private static function basicInfoSchema(): array
    {
        return [
            Section::make('Account')
                ->schema([
                    TextEntry::make('user.name')->label('Name'),
                    TextEntry::make('user.phone')->label('Phone')->placeholder('-')->suffix(CopyButton::suffix('Copy phone')),
                    TextEntry::make('user.email')->label('Email')->placeholder('-')->suffix(CopyButton::suffix('Copy email')),
                ])
                ->columns(3),

            Section::make('Personal')
                ->schema([
                    TextEntry::make('gender')->label('Gender')->badge(),
                    TextEntry::make('date_of_birth')->label('Date of Birth')->date('d M Y')->placeholder('-'),
                    TextEntry::make('blood_group')->label('Blood Group')->badge()->placeholder('-'),
                    TextEntry::make('religion')->label('Religion')->badge()->placeholder('-'),
                    TextEntry::make('nationality')->label('Nationality')->placeholder('-'),
                ])
                ->columns(3),

            Section::make('Address')
                ->schema([
                    ViewEntry::make('addresses')
                        ->hiddenLabel()
                        ->state(fn (TeacherProfile|StaffProfile $record) => $record->addresses)
                        ->view('filament.teacher.infolists.address-list'),
                ]),
        ];
    }
}
