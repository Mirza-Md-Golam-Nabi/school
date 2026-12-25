<?php

namespace App\Support;

use App\Enums\CertificateWording;
use App\Enums\MarksheetOrientation;
use App\Enums\StudentCertificateType;
use App\Models\Classes;
use App\Models\SchoolSetting;

/**
 * The school's choices for student certificates, each with a default: what
 * the papers are called and say, the page's direction, which classes get a
 * testimonial, whether the GPA prints and whether unpaid fees block issuing.
 */
class CertificateSettings
{
    public const TESTIMONIAL_CLASSES_SETTING = 'testimonial_class_ids';

    public const SHOW_GPA_SETTING = 'testimonial_show_gpa';

    public const BLOCK_ON_DUES_SETTING = 'certificate_block_on_dues';

    /**
     * Class 5, 8, 10 and 12 - `classes.order` is the class number.
     */
    private const DEFAULT_CLASS_ORDERS = [5, 8, 10, 12];

    /**
     * Classes whose students sit a board examination.
     */
    private const BOARD_CLASS_ORDERS = [10, 12];

    /**
     * The classes a testimonial is given for.
     *
     * @return list<int>
     */
    public static function testimonialClassIds(): array
    {
        $chosen = json_decode((string) SchoolSetting::get(self::TESTIMONIAL_CLASSES_SETTING), true);

        return is_array($chosen)
            ? array_map(intval(...), $chosen)
            : Classes::query()->whereIn('order', self::DEFAULT_CLASS_ORDERS)->pluck('id')->all();
    }

    public static function hasBoardExam(?Classes $class): bool
    {
        return in_array($class?->order, self::BOARD_CLASS_ORDERS, true);
    }

    /**
     * Whether the GPA of the school's own exam prints on a testimonial.
     */
    public static function showsGpa(): bool
    {
        return (bool) SchoolSetting::get(self::SHOW_GPA_SETTING, '1');
    }

    public static function blocksOnDues(): bool
    {
        return (bool) SchoolSetting::get(self::BLOCK_ON_DUES_SETTING, '0');
    }

    public static function title(StudentCertificateType $type, string $language): string
    {
        return SchoolSetting::get(self::titleKey($type, $language)) ?: $type->defaultTitle($language);
    }

    public static function orientation(StudentCertificateType $type): MarksheetOrientation
    {
        return MarksheetOrientation::tryFrom((string) SchoolSetting::get(self::orientationKey($type))) ?? $type->defaultOrientation();
    }

    public static function wording(CertificateWording $wording, string $language): string
    {
        return SchoolSetting::get(self::wordingKey($wording, $language)) ?: $wording->defaultText($language);
    }

    public static function titleKey(StudentCertificateType $type, string $language): string
    {
        return "certificate_title_{$type->value}_{$language}";
    }

    public static function orientationKey(StudentCertificateType $type): string
    {
        return "certificate_orientation_{$type->value}";
    }

    public static function wordingKey(CertificateWording $wording, string $language): string
    {
        return "certificate_wording_{$wording->value}_{$language}";
    }
}
