<?php

namespace App\Filament\Resources\Concerns;

use App\Actions\Attendance\SaveCardNumbersAction;
use App\Models\DeviceUser;
use Closure;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The "Card Number" field of the student, teacher and staff forms and of a
 * device's people list. It loads, checks and saves the number by itself, so a
 * form only has to contain it.
 */
class CardNumberField
{
    /**
     * @param  Closure|null  $personUsing  Finds the person while the form has no record yet (e.g. from a Person select).
     */
    public static function make(?Closure $personUsing = null): TextInput
    {
        $person = fn (TextInput $component, ?Model $record): ?Model => self::personOf($record)
            ?? ($personUsing ? $component->evaluate($personUsing) : null);

        return TextInput::make('card_number')
            ->label('Card Number')
            ->inputMode('numeric')
            ->maxLength(50)
            ->helperText('RFID কার্ডের গায়ে লেখা নম্বর, যেমন 0001120816। সামনের শূন্যগুলো বাদ দিয়ে সেভ হবে।')
            ->dehydrated(false)
            ->rules([
                fn (TextInput $component, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component, $record, $person): void {
                    $errors = app(SaveCardNumbersAction::class)->errors([['person' => $person($component, $record), 'card_number' => $value]]);

                    if ($errors !== []) {
                        $fail($errors[0]);
                    }
                },
            ])
            ->loadStateFromRelationshipsUsing(fn (TextInput $component, ?Model $record) => $component->state(self::personOf($record)?->cardNumber()))
            ->saveRelationshipsUsing(function (TextInput $component, ?Model $record, ?string $state, string $operation): void {
                $holder = self::personOf($record);

                // A create form may land on someone who already has a card: leaving the field empty keeps it.
                if (! $holder || (blank($state) && $operation === 'create')) {
                    return;
                }

                $errors = app(SaveCardNumbersAction::class)->handle([['person' => $holder, 'card_number' => $state]])['errors'];

                if ($errors !== []) {
                    throw ValidationException::withMessages([$component->getStatePath() => $errors[0]]);
                }
            });
    }

    private static function personOf(?Model $record): ?Model
    {
        return $record instanceof DeviceUser ? $record->enrollable : $record;
    }
}
