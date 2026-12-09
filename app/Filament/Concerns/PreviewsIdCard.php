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
 * Shows how a teacher's or staff member's ID card will look and lets the
 * viewer drag and zoom the profile photo inside the round frame, then save
 * that placement for every card printed from now on. Used both by the
 * person's own My ID Card page and by the school's admin pages for one person.
 */
trait PreviewsIdCard
{
    /**
     * The profile whose card is shown and whose photo placement is saved.
     */
    abstract protected function idCardProfile(): TeacherProfile|StaffProfile;

    public function savePhotoPosition(float $x, float $y, float $zoom): void
    {
        $profile = $this->idCardProfile();
        $position = new IdCardPhotoPosition($x, $y, $zoom);

        $profile->update(['id_card_photo_position' => $position->toArray()]);

        Notification::make()
            ->title('ছবির পজিশন সেভ হয়েছে।')
            ->body($this->isOwnIdCard($profile)
                ? 'এখন থেকে আপনার ID কার্ড এই পজিশনেই ছাপা হবে।'
                : 'এখন থেকে '.$profile->user?->name.'-এর ID কার্ড এই পজিশনেই ছাপা হবে।')
            ->success()
            ->send();
    }

    public function resetPhotoPosition(): void
    {
        $this->idCardProfile()->update(['id_card_photo_position' => null]);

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
        $profile = $this->idCardProfile()->load(['user', 'addresses']);
        $card = $this->idCardKind($profile);
        $layout = $card['layout'];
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
            'isOwnCard' => $this->isOwnIdCard($profile),
            'role' => $card['role'],
            'pdfUrl' => $card['pdfUrl'],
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

    /**
     * Whether the signed-in user is looking at their own card.
     */
    protected function isOwnIdCard(TeacherProfile|StaffProfile $profile): bool
    {
        return $profile->user_id === auth()->id();
    }

    /**
     * The card layout, the role printed on it and where it opens as a PDF.
     *
     * @return array{layout: class-string<TeacherIdCardLayout|StaffIdCardLayout>, role: string, pdfUrl: string}
     */
    private function idCardKind(TeacherProfile|StaffProfile $profile): array
    {
        return $profile instanceof TeacherProfile
            ? [
                'layout' => TeacherIdCardLayout::class,
                'role' => 'TEACHER',
                'pdfUrl' => route('teacher-id-cards.teacher.view', ['teacher' => $profile->id]),
            ]
            : [
                'layout' => StaffIdCardLayout::class,
                'role' => 'STAFF',
                'pdfUrl' => route('staff-id-cards.staff.view', ['staff' => $profile->id]),
            ];
    }

    private function publicUrl(mixed $path): ?string
    {
        $storage = Storage::disk('public');

        return (is_string($path) && $path !== '' && $storage->exists($path)) ? $storage->url($path) : null;
    }
}
