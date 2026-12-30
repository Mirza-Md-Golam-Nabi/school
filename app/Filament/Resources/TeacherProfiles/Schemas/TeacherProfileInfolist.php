<?php

namespace App\Filament\Resources\TeacherProfiles\Schemas;

use App\Actions\BuildTeacherClassSubjectsAction;
use App\Filament\Resources\Concerns\CopyButton;
use App\Models\TeacherProfile;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class TeacherProfileInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                ViewEntry::make('profile_header')
                    ->hiddenLabel()
                    ->view('filament.resources.teacher-profiles.infolists.profile-header'),

                static::tabs([
                    static::tab('Classes & Subjects', Heroicon::OutlinedBookOpen, [
                        ViewEntry::make('class_subjects')
                            ->hiddenLabel()
                            ->view('filament.resources.teacher-profiles.infolists.class-subjects')
                            ->viewData(fn (TeacherProfile $record): array => [
                                'classes' => app(BuildTeacherClassSubjectsAction::class)->handle($record->id),
                            ]),
                    ]),
                ], [
                    TextEntry::make('card_number')
                        ->label('Card Number')
                        ->state(fn (TeacherProfile $record): ?string => $record->cardNumber())
                        ->placeholder('-'),
                    TextEntry::make('defaultSchoolAccount.name')->label('Default Salary Account')->placeholder('-'),
                    ImageEntry::make('signature')
                        ->label('Signature')
                        ->disk('public')
                        ->visibility('public')
                        ->imageHeight(48)
                        ->placeholder('-'),
                ]),
            ]);
    }

    /**
     * The profile tabs shared by the admin's View page and the teacher's own
     * My Profile page.
     *
     * @param  array<int, Tab>  $extraTabs
     * @param  array<int, Component>  $extraProfessionalEntries
     */
    public static function tabs(array $extraTabs = [], array $extraProfessionalEntries = []): Tabs
    {
        return Tabs::make('Profile')
            ->columnSpanFull()
            ->extraAttributes(['class' => 'fi-teacher-profile-tabs'])
            ->tabs([
                static::tab('Basic Info', Heroicon::OutlinedUser, static::basicInfoSchema()),
                static::tab('Professional Info', Heroicon::OutlinedBriefcase, static::professionalInfoSchema($extraProfessionalEntries)),
                ...$extraTabs,
            ]);
    }

    /**
     * @param  array<int, Component>  $schema
     */
    private static function tab(string $label, Heroicon $icon, array $schema): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->extraAttributes(['class' => 'text-xs sm:text-sm'])
            ->schema($schema);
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
                        ->state(fn (TeacherProfile $record) => $record->addresses)
                        ->view('filament.teacher.infolists.address-list'),
                ]),
        ];
    }

    /**
     * @param  array<int, Component>  $extraEntries
     * @return array<int, Component>
     */
    private static function professionalInfoSchema(array $extraEntries): array
    {
        return [
            Section::make('Professional')
                ->schema([
                    TextEntry::make('designation')->label('Designation')->placeholder('-'),
                    TextEntry::make('department')->label('Department')->placeholder('-'),
                    TextEntry::make('qualification')->label('Qualification')->placeholder('-'),
                    TextEntry::make('joining_date')->label('Joining Date')->date('d M Y')->placeholder('-'),
                    TextEntry::make('status')->label('Status')->badge(),
                    ...$extraEntries,
                ])
                ->columns(3),
        ];
    }
}
