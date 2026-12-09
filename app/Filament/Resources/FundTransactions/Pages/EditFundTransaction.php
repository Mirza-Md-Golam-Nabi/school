<?php

namespace App\Filament\Resources\FundTransactions\Pages;

use App\Filament\Resources\FundTransactions\FundTransactionResource;
use App\Models\TransactionCategory;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFundTransaction extends EditRecord
{
    protected static string $resource = FundTransactionResource::class;

    /**
     * The type is a snapshot of the category's type, taken when the
     * transaction was recorded. It is only taken again when the category
     * itself is changed - re-reading it on every save would silently flip
     * an old transaction (and the account balance) if the category's type
     * had been changed since.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ((int) $data['transaction_category_id'] !== (int) $this->record->getOriginal('transaction_category_id')) {
            $data['type'] = TransactionCategory::findOrFail($data['transaction_category_id'])->type;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
