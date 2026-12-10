<?php

namespace App\Filament\Resources\AccountTransfers\Pages;

use App\Actions\EnsureAccountsStayInCreditAction;
use App\Filament\Resources\AccountTransfers\AccountTransferResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAccountTransfer extends EditRecord
{
    protected static string $resource = AccountTransferResource::class;

    /**
     * Undo the transfer as it was saved, apply it as edited, and refuse if an
     * account would go below zero because of the edit.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $oldAmount = (float) $this->record->getOriginal('amount');
        $newAmount = (float) $data['amount'];

        $changes = EnsureAccountsStayInCreditAction::addChange([], $this->record->getOriginal('from_account_id'), $oldAmount);
        $changes = EnsureAccountsStayInCreditAction::addChange($changes, $this->record->getOriginal('to_account_id'), -$oldAmount);
        $changes = EnsureAccountsStayInCreditAction::addChange($changes, $data['from_account_id'], -$newAmount);
        $changes = EnsureAccountsStayInCreditAction::addChange($changes, $data['to_account_id'], $newAmount);

        app(EnsureAccountsStayInCreditAction::class)->handle($changes);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
