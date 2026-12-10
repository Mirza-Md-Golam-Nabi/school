<?php

namespace App\Filament\Resources\AccountTransfers\Pages;

use App\Actions\EnsureAccountsStayInCreditAction;
use App\Filament\Resources\AccountTransfers\AccountTransferResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAccountTransfer extends CreateRecord
{
    protected static string $resource = AccountTransferResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        app(EnsureAccountsStayInCreditAction::class)->handle(
            EnsureAccountsStayInCreditAction::addChange([], $data['from_account_id'], -(float) $data['amount']),
        );

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
