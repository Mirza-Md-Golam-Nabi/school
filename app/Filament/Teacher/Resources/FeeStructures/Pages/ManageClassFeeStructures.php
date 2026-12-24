<?php

namespace App\Filament\Teacher\Resources\FeeStructures\Pages;

use App\Filament\Resources\FeeStructures\Pages\ManageClassFeeStructures as AdminManageClassFeeStructures;
use App\Filament\Teacher\Resources\FeeStructures\FeeStructureResource;
use Filament\Actions\Action;

/**
 * One of the teacher's own classes' fee structures - with the admin's
 * "Generate Monthly Invoices" only under the generate permission and
 * "Copy to New Session" / "New" only under the create permission.
 */
class ManageClassFeeStructures extends AdminManageClassFeeStructures
{
    protected static string $resource = FeeStructureResource::class;

    public function mount(): void
    {
        parent::mount();

        abort_unless(in_array($this->classId, FeeStructureResource::ownClassIds(), true), 403);
    }

    protected function canGenerateInvoices(): bool
    {
        return FeeStructureResource::canGenerateInvoices();
    }

    protected function getHeaderActions(): array
    {
        return collect(parent::getHeaderActions())
            ->each(function (Action $action): void {
                if (in_array($action->getName(), ['copyToNewSession', 'create'], true)) {
                    $action->visible(fn (): bool => (bool) $this->classId && FeeStructureResource::canCreate());
                }
            })
            ->all();
    }
}
