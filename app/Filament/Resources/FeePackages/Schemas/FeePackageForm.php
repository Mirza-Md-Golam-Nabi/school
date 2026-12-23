<?php

namespace App\Filament\Resources\FeePackages\Schemas;

use App\Models\FeeType;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class FeePackageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Package Name')
                    ->required()
                    ->maxLength(100)
                    ->placeholder('e.g. Admission Package')
                    ->columnSpanFull(),

                Radio::make('is_active')
                    ->label('Is Active?')
                    ->default(true)
                    ->boolean()
                    ->inline()
                    ->inlineLabel(false),

                Repeater::make('items')
                    ->label('Fees in this Package')
                    ->helperText('টাকার অঙ্ক আসবে প্রতিটা ক্লাসের Fee Structure থেকে। আংশিক টাকা দিলে উপরের ফি আগে পরিশোধ হবে - টেনে ক্রম বদলান।')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->simple(
                        Select::make('fee_type_id')
                            ->label('Fee Type')
                            ->options(fn (): array => FeeType::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(fn (FeeType $feeType): array => [
                                    $feeType->id => $feeType->name.' ('.($feeType->is_monthly ? 'Monthly' : 'One-time').')',
                                ])
                                ->all())
                            ->required()
                            ->searchable()
                            ->distinct()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    )
                    ->minItems(1)
                    ->addActionLabel('Add Fee')
                    ->columnSpanFull(),
            ]);
    }
}
