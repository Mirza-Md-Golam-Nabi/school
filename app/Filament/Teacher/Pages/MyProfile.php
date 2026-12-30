<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Resources\TeacherProfiles\Schemas\TeacherProfileInfolist;
use App\Filament\Teacher\Pages\Auth\EditProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class MyProfile extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'My Profile';

    protected static bool $shouldRegisterNavigation = false;

    public function getTitle(): string
    {
        return 'My Profile';
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('editProfile')
                ->label('Edit Profile')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->url(fn (): string => EditProfile::getUrl()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $profile = $this->getTeacherProfile();

        if (! $profile) {
            return $schema->components([
                TextEntry::make('empty')
                    ->hiddenLabel()
                    ->state('No profile information found.'),
            ]);
        }

        return $schema
            ->record($profile)
            ->components([
                TeacherProfileInfolist::tabs(),
            ]);
    }

    private function getTeacherProfile(): ?TeacherProfile
    {
        /** @var User $user */
        $user = auth()->user();

        return TeacherProfile::where('user_id', $user->id)
            ->with(['user', 'addresses'])
            ->first();
    }
}
