<?php

namespace App\Filament\Teacher\Resources\StudentFeeInvoices\Pages;

use App\Filament\Concerns\EnforcesAssignedFeeDiscount;
use App\Filament\Teacher\Resources\StudentFeeInvoices\StudentFeeInvoiceResource;
use App\Models\StudentFeeInvoice;
use App\Notifications\Concerns\NotifiesStudentFeeInvoice;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudentFeeInvoice extends EditRecord
{
    use EnforcesAssignedFeeDiscount;
    use NotifiesStudentFeeInvoice;

    protected static string $resource = StudentFeeInvoiceResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var StudentFeeInvoice $invoice */
        $invoice = $this->getRecord();

        return $this->withAssignedDiscount($data, $invoice);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (): bool => static::getResource()::canDelete($this->getRecord())),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterSave(): void
    {
        $this->notifyFeeInvoiceUpdated($this->getRecord());
    }
}
