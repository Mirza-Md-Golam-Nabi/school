<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Filament\Resources\FeeStructures\Actions\FeeStructureActions;
use App\Filament\Resources\FeeStructures\Pages\ListFeeStructures as AdminListFeeStructures;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use App\Models\Classes;
use Filament\Actions\Action;
use Illuminate\Support\Collection;

/**
 * The admin's class cards of fee structures, for the teacher's own classes
 * only - generating invoices and copying to a new session cover those
 * classes alone.
 */
class ListFeeStructures extends AdminListFeeStructures
{
    protected static string $resource = FeeStructureResource::class;

    /**
     * @return array{classes: Collection<int, Classes>}
     */
    protected function getViewData(): array
    {
        $classes = parent::getViewData()['classes']
            ->filter(fn (Classes $class): bool => FeeStructureResource::isOwnClass($class->id))
            ->values();

        return ['classes' => $classes];
    }

    protected function getHeaderActions(): array
    {
        return [
            self::generateInvoicesAction(),
            FeeStructureActions::copyToNewSession(fn (): array => FeeStructureResource::ownClassIds())
                ->visible(fn (): bool => FeeStructureResource::canCreate()),
            Action::make('create')
                ->label('Add Fee Structure')
                ->url(FeeStructureResource::getUrl('create'))
                ->icon('heroicon-o-plus')
                ->visible(fn (): bool => FeeStructureResource::canCreate()),
        ];
    }

    /**
     * "Generate Invoices" for the teacher's own classes - also offered on the
     * teacher's Fee Invoices pages.
     */
    public static function generateInvoicesAction(): Action
    {
        return FeeStructureActions::generateInvoices(fn (): array => FeeStructureResource::ownClassIds())
            ->visible(fn (): bool => FeeStructureResource::canGenerateInvoices());
    }
}
