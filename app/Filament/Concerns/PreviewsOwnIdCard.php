<?php

namespace App\Filament\Concerns;

use App\Actions\BuildStaffIdCardsPdfAction;
use App\Models\SchoolSetting;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Support\IdCardLogo;
use App\Support\IdCardPhotoPosition;
use App\Support\QrCodeImage;
use App\Support\StaffIdCardLayout;
use App\Support\TeacherIdCardLayout;
use BackedEnum;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Shows a teacher or staff member how their own ID card will look and lets
 * them drag and zoom their profile photo inside the round frame, then save
 * that placement for every card printed from now on.
 */
trait PreviewsOwnIdCard
{
    /**
     * The signed-in person's profile, whose card is shown.
     */
    abstract protected function ownIdCardProfile(): TeacherProfile|StaffProfile;

    /**
     * @return class-string<TeacherIdCardLayout|StaffIdCardLayout>
     */
    abstract protected function ownIdCardLayout(): string;

    /**
     * The role printed on the card, e.g. TEACHER or STAFF.
     */
    abstract protected function ownIdCardRole(): string;

    /**
     * Where the person's own card opens as a PDF.
     */
    abstract protected function ownIdCardPdfUrl(TeacherProfile|StaffProfile $profile): string;

    public function savePhotoPosition(float $x, float $y, float $zoom): void
    {
        $position = new IdCardPhotoPosition($x, $y, $zoom);

        $this->ownIdCardProfile()->update(['id_card_photo_position' => $position->toArray()]);

        Notification::make()
            ->title('ছবির পজিশন সেভ হয়েছে।')
            ->body('এখন থেকে আপনার ID কার্ড এই পজিশনেই ছাপা হবে।')
            ->success()
            ->send();
    }

    public function resetPhotoPosition(): void
    {
        $this->ownIdCardProfile()->update(['id_card_photo_position' => null]);

        Notification::make()
            ->title('ছবির পজিশন ডিফল্টে ফিরে গেছে।')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $profile = $this->ownIdCardProfile()->load(['user', 'addresses']);
        $layout = $this->ownIdCardLayout();
        $template = $layout::template();
        // Teacher and staff cards are printed on the same sheet layout, so share one size.
        $width = BuildStaffIdCardsPdfAction::CARD_WIDTH;
        $height = BuildStaffIdCardsPdfAction::CARD_HEIGHT;

        $resolve = fn (array $fields): array => collect($fields)
            ->map(fn (BackedEnum $field): array => [
                'shortLabel' => $field->shortLabel(),
                'label' => mb_strtoupper($field->getLabel()),
                'value' => $field->valueFor($profile),
                'isBloodGroup' => $field->value === 'blood_group',
            ])
            ->filter(fn (array $detail): bool => $detail['value'] !== null)
            ->values()
            ->all();

        return [
            'person' => $profile,
            'role' => $this->ownIdCardRole(),
            'pdfUrl' => $this->ownIdCardPdfUrl($profile),
            'photoUrl' => $profile->user?->getFilamentAvatarUrl(),
            'position' => $profile->idCardPhotoPosition(),
            'theme' => $template->theme(),
            'ring' => 'rgb('.implode(',', $template->photoRing()).')',
            'front' => $template->backgroundDataUri('front', $width, $height),
            'back' => $template->backgroundDataUri('back', $width, $height),
            'cardWidth' => $width,
            'cardHeight' => $height,
            'frontDetails' => $resolve($layout::frontFields()),
            'backDetails' => $resolve($layout::backFields()),
            'issueDate' => $layout::issueDate(),
            'qrImage' => $layout::showsQrCode() && ($verificationUrl = $profile->idCardVerificationUrl()) !== null
                ? QrCodeImage::svgDataUri($verificationUrl)
                : null,
            'schoolName' => (string) SchoolSetting::get('school_name', ''),
            'schoolAddress' => (string) SchoolSetting::get('school_address', ''),
            'schoolLogoUrl' => IdCardLogo::dataUri($layout::logoColour()),
            'principalSignatureUrl' => $this->publicUrl(SchoolSetting::get('principal_signature')),
            'signatoryTitle' => SchoolSetting::headSignatoryTitle(),
        ];
    }

    private function publicUrl(mixed $path): ?string
    {
        $storage = Storage::disk('public');

        return (is_string($path) && $path !== '' && $storage->exists($path)) ? $storage->url($path) : null;
    }
}
