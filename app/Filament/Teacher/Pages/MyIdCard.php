<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Concerns\PreviewsOwnIdCard;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\TeacherIdCardLayout;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Shows the teacher how their ID card will look and lets them drag and zoom
 * their profile photo inside the round frame, then save that placement for
 * every card printed from now on.
 */
class MyIdCard extends Page
{
    use PreviewsOwnIdCard;

    protected string $view = 'filament.pages.my-id-card';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'My ID Card';

    protected static ?string $title = 'My ID Card';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->teacherProfile !== null;
    }

    protected function ownIdCardProfile(): TeacherProfile
    {
        /** @var User $user */
        $user = auth()->user();

        $profile = $user->teacherProfile;

        abort_if($profile === null, 403);

        return $profile;
    }

    protected function ownIdCardLayout(): string
    {
        return TeacherIdCardLayout::class;
    }

    protected function ownIdCardRole(): string
    {
        return 'TEACHER';
    }

    protected function ownIdCardPdfUrl(TeacherProfile|StaffProfile $profile): string
    {
        return route('teacher-id-cards.teacher.view', ['teacher' => $profile->id]);
    }
}
