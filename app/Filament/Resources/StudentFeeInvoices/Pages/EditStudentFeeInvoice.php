<?php

namespace App\Filament\Resources\StudentFeeInvoices\Pages;

use App\Filament\Concerns\EnforcesAssignedFeeDiscount;
use App\Filament\Resources\StudentFeeInvoices\Actions\FeeDefaultActions;
use App\Filament\Resources\StudentFeeInvoices\StudentFeeInvoiceResource;
use App\Models\StudentFeeInvoice;
use App\Notifications\Concerns\NotifiesStudentFeeInvoice;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudentFeeInvoice extends EditRecord
{
    use EnforcesAssignedFeeDiscount;
    use NotifiesStudentFeeInvoice;

    protected static string $resource = StudentFeeInvoiceResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $student = $this->getRecord()->loadMissing('student')->student;

        if ($student) {
            $data['class_id_filter'] = $student->current_class_id;
        }

        return $data;
    }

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
            FeeDefaultActions::markInvoice()
                ->after(fn () => $this->reloadPage()),
            FeeDefaultActions::recoverInvoice()
                ->after(fn () => $this->reloadPage()),
            DeleteAction::make(),
        ];
    }

    /**
     * Status বদলের পর form-এর status (disabled/enabled) নতুন অবস্থা অনুযায়ী দেখাতে।
     */
    private function reloadPage(): void
    {
        $this->redirect(StudentFeeInvoiceResource::getUrl('edit', ['record' => $this->getRecord()]));
    }

    protected function afterSave(): void
    {
        $this->notifyFeeInvoiceUpdated($this->getRecord());
    }
}
