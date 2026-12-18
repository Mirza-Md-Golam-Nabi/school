<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\FaqAudience;
use App\Enums\Permissions\FaqPermission;
use App\Filament\Concerns\ListsFaqs;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Only the FAQs written for teachers, and only when the admin has given the
 * teacher the "view_faqs" permission (Roles page).
 */
class Faqs extends Page
{
    use ListsFaqs;

    protected string $view = 'filament.pages.faqs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $navigationLabel = 'FAQ';

    protected static ?string $title = 'FAQ - সাধারণ প্রশ্ন-উত্তর';

    protected static ?string $slug = 'faqs';

    protected static ?int $navigationSort = 90;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return (bool) $user?->isTeacher() && $user->can(FaqPermission::VIEW_FAQS->value);
    }

    protected function faqAudience(): ?FaqAudience
    {
        return FaqAudience::Teacher;
    }
}
