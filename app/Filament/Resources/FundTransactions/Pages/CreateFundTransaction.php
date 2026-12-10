<?php

namespace App\Filament\Resources\FundTransactions\Pages;

use App\Actions\EnsureAccountsStayInCreditAction;
use App\Enums\TransactionType;
use App\Filament\Resources\FundTransactions\FundTransactionResource;
use App\Models\TransactionCategory;
use Filament\Resources\Pages\CreateRecord;

class CreateFundTransaction extends CreateRecord
{
    protected static string $resource = FundTransactionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = TransactionCategory::findOrFail($data['transaction_category_id'])->type;
        $data['created_by'] = auth()->id();

        if ($data['type'] === TransactionType::Expense) {
            app(EnsureAccountsStayInCreditAction::class)->handle(
                EnsureAccountsStayInCreditAction::addChange([], $data['school_account_id'], -(float) $data['amount']),
            );
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
