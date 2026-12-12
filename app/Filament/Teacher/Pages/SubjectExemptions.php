<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Concerns\ManagesSubjectExemptions;
use App\Support\ClassTeacherAccess;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * A class teacher's subject exemptions - only for the classes they are
 * class teacher of.
 */
class SubjectExemptions extends Page implements HasTable
{
    use InteractsWithTable;
    use ManagesSubjectExemptions;

    protected string $view = 'filament.shared.subject-exemptions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 3;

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
        return ClassTeacherAccess::classIds(Auth::user()) !== [];
    }

    public function table(Table $table): Table
    {
        return $this->exemptionsTable($table);
    }

    protected function exemptionClassIds(): ?array
    {
        return ClassTeacherAccess::classIds(Auth::user());
    }

    protected function canEditExemptions(): bool
    {
        return true;
    }

    /** A class teacher downloads the current session at once. */
    protected function exemptionPdfAsksForSession(): bool
    {
        return false;
    }
}
