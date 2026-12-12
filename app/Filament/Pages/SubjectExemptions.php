<?php

namespace App\Filament\Pages;

use App\Enums\Permissions\AcademicPermission;
use App\Filament\Concerns\ManagesSubjectExemptions;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Every class's subject exemptions: students who do not sit a subject by
 * academic rule, so it counts nowhere in their result.
 */
class SubjectExemptions extends Page implements HasTable
{
    use InteractsWithTable;
    use ManagesSubjectExemptions;

    protected string $view = 'filament.shared.subject-exemptions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string|UnitEnum|null $navigationGroup = 'Academic Structure';

    protected static ?int $navigationSort = 7;

    public static function getNavigationLabel(): string
    {
        return __('Subject Exemptions');
    }

    public function getTitle(): string|Htmlable
    {
        return $this->exemptionsPageTitle();
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(AcademicPermission::VIEW_ACADEMIC->value);
    }

    public function table(Table $table): Table
    {
        return $this->exemptionsTable($table);
    }

    protected function exemptionClassIds(): ?array
    {
        return null;
    }

    protected function canEditExemptions(): bool
    {
        return (bool) auth()->user()?->can(AcademicPermission::EDIT_ACADEMIC->value);
    }

    /** Admins pick the session of the PDF. */
    protected function exemptionPdfAsksForSession(): bool
    {
        return true;
    }
}
