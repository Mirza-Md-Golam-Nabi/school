<?php

namespace App\Actions\Attendance;

use App\Models\DeviceUser;
use App\Models\RfidCard;
use App\Support\CardNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The only place where RFID card numbers are checked and saved - one person's
 * number from a form and a whole Excel file go through the same rules.
 */
class SaveCardNumbersAction
{
    public function __construct(private EnrollPersonOnDevicesAction $enrollPerson) {}

    /**
     * Saves everyone's number, or nobody's when anything is wrong. An empty number
     * clears the person's card. People who get a number are also given an enroll ID
     * on the devices they are not on yet, otherwise the card could never reach them -
     * unless the numbers are for one device's own people only.
     *
     * @param  array<array-key, array{person: Model, card_number: mixed}>  $entries
     * @return array{saved: int, errors: array<array-key, string>}
     */
    public function handle(array $entries, bool $enrollOnOtherDevices = true): array
    {
        $errors = $this->errors($entries);

        if ($errors !== []) {
            return ['saved' => 0, 'errors' => $errors];
        }

        $changes = collect($entries)
            ->map(function (array $entry): array {
                $entry['person']->loadMissing('rfidCard');

                return [...$entry, 'card_number' => CardNumber::normalize($entry['card_number'])];
            })
            ->filter(fn (array $entry): bool => $entry['card_number'] !== $entry['person']->cardNumber());

        if ($changes->isEmpty()) {
            return ['saved' => 0, 'errors' => []];
        }

        (new RfidCard)->getConnection()->transaction(function () use ($changes): void {
            // Free every number that is about to move, so two people can swap cards.
            RfidCard::query()->whereKey($changes->map(fn (array $entry): ?int => $entry['person']->rfidCard?->id)->filter())->update(['card_number' => null]);
            $this->cardsWithNumbers($changes->pluck('card_number'))->each->delete();

            foreach ($changes as $entry) {
                $card = $entry['person']->rfidCard ?? $entry['person']->rfidCard()->make();
                $card->setRelation('holder', $entry['person']);
                $card->fill(['card_number' => $entry['card_number']])->save();
                $entry['person']->setRelation('rfidCard', $card);
            }
        });

        if ($enrollOnOtherDevices) {
            $changes->whereNotNull('card_number')->each(fn (array $entry) => $this->enrollPerson->handle($entry['person']));
        }

        return ['saved' => $changes->count(), 'errors' => []];
    }

    /**
     * What is wrong with each entry, under the entry's own key. The person is null
     * while a new profile is still being filled in.
     *
     * @param  array<array-key, array{person: Model|null, card_number: mixed}>  $entries
     * @return array<array-key, string>
     */
    public function errors(array $entries): array
    {
        $numbers = array_map(fn (array $entry): ?string => CardNumber::normalize($entry['card_number']), $entries);
        $people = array_map(fn (array $entry): ?string => $entry['person'] ? $this->personKey($entry['person']->getMorphClass(), $entry['person']->getKey()) : null, $entries);
        $holders = $this->cardsWithNumbers(collect($numbers))->keyBy('card_number');

        $errors = [];
        $seen = [];

        foreach ($numbers as $key => $number) {
            if ($number === null) {
                continue;
            }

            if (! CardNumber::isValid($number)) {
                $errors[$key] = "কার্ড নম্বর \"{$number}\" ঠিক নেই - শুধু সংখ্যা হবে, সর্বোচ্চ ".CardNumber::MAX_VALUE.' পর্যন্ত (ডিভাইস এর বড় নম্বর রাখতে পারে না)।';

                continue;
            }

            if (array_key_exists($number, $seen)) {
                $errors[$key] = "কার্ড নম্বর {$number} একাধিক জনকে দেওয়া হয়েছে"
                    .($entries[$seen[$number]]['person'] ? ' - আগে আছে '.DeviceUser::describePerson($entries[$seen[$number]]['person']).'-এর ঘরে।' : '।');

                continue;
            }

            $seen[$number] = $key;
            $holder = $holders->get($number);

            // Someone listed here too is getting another number (or none) at the same time.
            if (! $holder || in_array($this->personKey($holder->holder_type, $holder->holder_id), $people, true) || $holder->isReleasable()) {
                continue;
            }

            $errors[$key] = "কার্ড নম্বর {$number} আগে থেকেই ".DeviceUser::describePerson($holder->holder).'-এর নামে আছে।'
                .(DeviceUser::isActivePerson($holder->holder) ? '' : ' তিনি এখন active নন - আগে তাঁকে ডিভাইস থেকে সরান, তারপর কার্ডটা অন্যকে দেওয়া যাবে।');
        }

        return $errors;
    }

    /**
     * @param  Collection<array-key, string|null>  $numbers
     * @return Collection<int, RfidCard>
     */
    private function cardsWithNumbers(Collection $numbers): Collection
    {
        return $numbers->filter()->unique()->chunk(500)->flatMap(
            fn (Collection $chunk) => RfidCard::query()->whereIn('card_number', $chunk)->with('holder')->get()
        );
    }

    private function personKey(string $type, int $id): string
    {
        return "{$type}:{$id}";
    }
}
