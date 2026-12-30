<?php

namespace App\Filament\Resources\TeacherProfiles\Schemas;

use App\Actions\BuildTeacherClassSubjectsAction;
use App\Filament\Resources\Concerns\EmployeeProfileInfolist;
use App\Models\TeacherProfile;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Component;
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
                EmployeeProfileInfolist::header('Teacher ID', ['qualification'], ['designation', 'department']),

                static::tabs(EmployeeProfileInfolist::officeEntries('signature'), [
                    EmployeeProfileInfolist::tab('Classes & Subjects', Heroicon::OutlinedBookOpen, [
                        ViewEntry::make('class_subjects')
                            ->hiddenLabel()
                            ->view('filament.resources.teacher-profiles.infolists.class-subjects')
                            ->viewData(fn (TeacherProfile $record): array => [
                                'classes' => app(BuildTeacherClassSubjectsAction::class)->handle($record->id),
                            ]),
                    ]),
                ]),
            ]);
    }

    /**
     * The profile tabs shared by the admin's View page and the teacher's own
     * My Profile page.
     *
     * @param  array<int, Component>  $extraProfessionalEntries
     * @param  array<int, Tab>  $extraTabs
     */
    public static function tabs(array $extraProfessionalEntries = [], array $extraTabs = []): Tabs
    {
        return EmployeeProfileInfolist::tabs([
            ...EmployeeProfileInfolist::professionalEntries(['department', 'qualification']),
            ...$extraProfessionalEntries,
        ], $extraTabs);
    }
}
