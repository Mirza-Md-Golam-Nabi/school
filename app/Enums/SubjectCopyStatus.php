<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What copying one subject's config (from another exam or class default)
 * would do - shown beside each subject in the copy preview, before anything
 * is copied.
 */
enum SubjectCopyStatus: string implements HasLabel
{
    case Add = 'add';
    case Restore = 'restore';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case KeepExisting = 'keep_existing';
    case HasMarks = 'has_marks';
    case NotTaught = 'not_taught';
    case PaperConflict = 'paper_conflict';

    public function getLabel(): string
    {
        return match ($this) {
            self::Add => 'নতুন যোগ হবে',
            self::Restore => 'মুছে ফেলা বিষয় ফিরে আসবে',
            self::Update => 'নম্বর বদলাবে',
            self::Unchanged => 'একই আছে - কিছু বদলাবে না',
            self::KeepExisting => 'আগেই আছে - বদলাবে না',
            self::HasMarks => 'মার্কস দেওয়া হয়ে গেছে - বদলাবে না',
            self::NotTaught => 'এই ক্লাসে পড়ানো হয় না - বাদ যাবে',
            self::PaperConflict => 'এর মূল বিষয় / পত্র আগেই আছে - বাদ যাবে',
        };
    }

    /**
     * Whether copying the subject changes anything - only these can be
     * ticked in the preview.
     */
    public function willCopy(): bool
    {
        return in_array($this, [self::Add, self::Restore, self::Update], true);
    }
}
