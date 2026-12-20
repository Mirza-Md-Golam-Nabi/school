<?php

namespace App\Enums;

use App\Models\SchoolSetting;
use App\Support\PdfImage;
use Filament\Support\Contracts\HasLabel;

/**
 * The exam sheets whose header can carry the institute's logo. Each has its
 * own "show" and "position" choice in Institute Settings, on and on the left
 * unless the school changes it: beside the name the logo adds no height, so a
 * page keeps as many rows as it had.
 */
enum LogoSheet: string implements HasLabel
{
    case TabulationSheet = 'tabulation_sheet';
    case ExamReport = 'exam_report';

    public function getLabel(): string
    {
        return match ($this) {
            self::TabulationSheet => 'Tabulation Sheet',
            self::ExamReport => 'Exam Report',
        };
    }

    /**
     * School setting: "1" to print the logo, "0" not to.
     */
    public function showSetting(): string
    {
        return "{$this->value}_use_logo";
    }

    /**
     * School setting: where the logo prints, a MarksheetLogoPosition value.
     */
    public function positionSetting(): string
    {
        return "{$this->value}_logo_position";
    }

    public function showsLogo(): bool
    {
        return (bool) SchoolSetting::get($this->showSetting(), '1');
    }

    public function logoPosition(): MarksheetLogoPosition
    {
        return MarksheetLogoPosition::tryFrom((string) SchoolSetting::get($this->positionSetting(), ''))
            ?? MarksheetLogoPosition::Left;
    }

    /**
     * Local path of the logo to print, or null when it is switched off or
     * the school has not uploaded one.
     */
    public function logoPath(): ?string
    {
        return $this->showsLogo() ? PdfImage::path(SchoolSetting::get('school_logo')) : null;
    }
}
