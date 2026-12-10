<?php

namespace App\Filament\Resources\AccountTransfers\Schemas;

use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\SchoolAccount;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class AccountTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('from_account_id')
                    ->label('From Account')
                    ->options(fn (): array => self::accountOptions())
                    ->required()
                    ->searchable()
                    ->native(false)
                    ->live()
                    ->helperText('যে account থেকে টাকা যাবে')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                Select::make('to_account_id')
                    ->label('To Account')
                    ->options(fn (): array => self::accountOptions())
                    ->required()
                    ->searchable()
                    ->native(false)
                    ->different('from_account_id')
                    ->validationMessages(['different' => 'একই account-এ transfer করা যায় না।'])
                    ->disableOptionWhen(fn (string $value, Get $get): bool => (string) $get('from_account_id') === $value)
                    ->helperText('যে account-এ টাকা আসবে')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextInput::make('amount')
                    ->required()
                    ->numeric()
                    ->minValue(0.01)
                    ->prefix('৳')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                DatePicker::make('transfer_date')
                    ->label('Transfer Date')
                    ->required()
                    ->default(now())
                    ->native(false)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                Textarea::make('note')
                    ->nullable()
                    ->rows(2)
                    ->placeholder('e.g. সোনালী ব্যাংকে জমা, জমা স্লিপ নং ১২৩৪')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * "Cash (৳12,500.00)" - the balance helps pick an account that has the money.
     *
     * @return array<int, string>
     */
    private static function accountOptions(): array
    {
        return SchoolAccount::query()
            ->orderBy('name')
            ->get(['id', 'name', 'current_balance'])
            ->mapWithKeys(fn (SchoolAccount $account): array => [
                $account->id => "{$account->name} (৳".number_format((float) $account->current_balance, 2).')',
            ])
            ->all();
    }
}
