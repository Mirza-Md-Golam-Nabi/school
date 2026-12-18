<?php

namespace App\Filament\Pages;

use App\Enums\FaqAudience;
use App\Enums\Permissions\FaqPermission;
use App\Filament\Concerns\ListsFaqs;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Every FAQ (admin and teacher ones). Admin and super-admin always see it;
 * staff and other roles need the "view_faqs" permission.
 */
class Faqs extends Page
{
    use ListsFaqs;

    protected string $view = 'filament.pages.faqs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $navigationLabel = 'FAQ';

    protected static ?string $title = 'FAQ - সাধারণ প্রশ্ন-উত্তর';

    protected static ?string $slug = 'faqs';

    protected static ?int $navigationSort = 90;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->isAdmin() || $user->isSuperAdmin() || $user->can(FaqPermission::VIEW_FAQS->value);
    }

    protected function faqAudience(): ?FaqAudience
    {
        return null;
    }
}
