<?php

namespace App\Filament\Resources\FundTransactions\Pages;

use App\Actions\EnsureAccountsStayInCreditAction;
use App\Enums\TransactionType;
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

        $this->ensureAccountsStayInCredit($data);

        return $data;
    }

    /**
     * Undo the entry as it was saved, apply it as edited, and refuse if an
     * account the edit takes money from would go below zero.
     *
     * @param  array<string, mixed>  $data
     */
    private function ensureAccountsStayInCredit(array $data): void
    {
        $signedAmount = fn (TransactionType $type, float $amount): float => $type === TransactionType::Income ? $amount : -$amount;

        $oldType = $this->record->getOriginal('type');
        $newType = $data['type'] ?? $oldType;

        $changes = EnsureAccountsStayInCreditAction::addChange(
            [],
            $this->record->getOriginal('school_account_id'),
            -$signedAmount($oldType, (float) $this->record->getOriginal('amount')),
        );
        $changes = EnsureAccountsStayInCreditAction::addChange(
            $changes,
            $data['school_account_id'] ?? $this->record->getOriginal('school_account_id'),
            $signedAmount($newType, (float) ($data['amount'] ?? $this->record->getOriginal('amount'))),
        );

        app(EnsureAccountsStayInCreditAction::class)->handle($changes);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
