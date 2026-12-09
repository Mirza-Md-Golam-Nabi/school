<?php

namespace App\Filament\Concerns;

use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * An admin page that opens one teacher's or staff member's ID card preview,
 * picked by the profile id in the URL, so the school can drag and zoom that
 * person's photo and save it for them. The person can still change it later
 * from their own My ID Card page.
 */
trait EditsIdCardPhotoForProfile
{
    use PreviewsIdCard;
    use RequiresPermission;

    #[Url(as: 'profile')]
    public int $profileId = 0;

    /**
     * @return class-string<TeacherProfile|StaffProfile>
     */
    abstract protected static function idCardProfileModel(): string;

    /**
     * The ID card list page this page is opened from.
     *
     * @return class-string<Page>
     */
    abstract protected static function idCardListPage(): string;

    public static function getUrlForProfile(TeacherProfile|StaffProfile $profile): string
    {
        return static::getUrl(['profile' => $profile->id]);
    }

    public function mount(): void
    {
        $this->idCardProfile();
    }

    public function getTitle(): string|Htmlable
    {
        return 'ID Card Photo - '.$this->idCardProfile()->user?->name;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        $listPage = static::idCardListPage();

        return [
            $listPage::getUrl() => $listPage::getNavigationLabel(),
            '' => 'Photo Position',
        ];
    }

    protected function idCardProfile(): TeacherProfile|StaffProfile
    {
        return static::idCardProfileModel()::query()->findOrFail($this->profileId);
    }
}
