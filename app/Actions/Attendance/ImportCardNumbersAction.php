<?php

namespace App\Actions\Attendance;

use App\Models\AttendanceDevice;
use App\Models\DeviceUser;
use App\Support\CardNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use OpenSpout\Reader\XLSX\Reader;

class ImportCardNumbersAction
{
    public function __construct(private SaveCardNumbersAction $saveCardNumbers) {}

    /**
     * Saves the card numbers of a filled-in card Excel, reading every sheet. An empty
     * cell keeps the person's number. If any row is wrong nothing is saved. Given a
     * device, a number for someone who is not linked to it is wrong too.
     *
     * @return array{saved: int, errors: array<int, string>}
     */
    public function handle(string $path, ?AttendanceDevice $device = null): array
    {
        $rows = $this->readRows($path);

        if ($rows === null) {
            return ['saved' => 0, 'errors' => ['ফাইলে "'.BuildCardNumberSpreadsheetAction::ID_COLUMN.'" ও "'.BuildCardNumberSpreadsheetAction::CARD_COLUMN.'" কলাম নেই। "Download Card Excel" থেকে নেওয়া ফাইলটাই পূরণ করে আপলোড করুন।']];
        }

        $people = $this->peopleById(array_column($rows, 'id'), $device);
        $entries = [];
        $errors = [];
        $rowOfPerson = [];

        foreach ($rows as $place => $row) {
            if (! $people->has($row['id'])) {
                $errors[$place] = 'ID "'.$row['id'].'" দিয়ে কাউকে পাওয়া যায়নি - ID কলামের লেখা বদলাবেন না।';
            } elseif (isset($rowOfPerson[$row['id']])) {
                $errors[$place] = "একই জন ({$row['id']}) আগে {$rowOfPerson[$row['id']]}-এও আছেন।";
            } elseif ($device && $people->get($row['id'])->deviceEnrollments->isEmpty()) {
                $errors[$place] = DeviceUser::describePerson($people->get($row['id'])).' এই ডিভাইসের তালিকায় নেই - আগে "Link Enroll ID" দিয়ে যোগ করুন, অথবা সারিটা মুছে দিন।';
            } else {
                $rowOfPerson[$row['id']] = $place;
                $entries[$place] = ['person' => $people->get($row['id']), 'card_number' => $row['card_number']];
            }
        }

        $errors += $this->saveCardNumbers->errors($entries);

        if ($errors !== []) {
            // Back in the file's own order.
            $ordered = array_replace(array_intersect_key($rows, $errors), $errors);

            return ['saved' => 0, 'errors' => array_values(array_map(fn (string $place, string $error): string => "{$place}: {$error}", array_keys($ordered), $ordered))];
        }

        return ['saved' => $this->saveCardNumbers->handle($entries, enrollOnOtherDevices: $device === null)['saved'], 'errors' => []];
    }

    /**
     * The rows with a card number, keyed by where they are ("Class 6, Row 5"), or null
     * when no sheet has the needed columns.
     *
     * @return array<string, array{id: string, card_number: mixed}>|null
     */
    private function readRows(string $path): ?array
    {
        $reader = new Reader;
        $reader->open($path);

        $rows = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            $columns = null;

            foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                $values = $row->toArray();

                if ($columns === null) {
                    $headers = array_map(fn (mixed $header): string => is_scalar($header) ? mb_strtolower(trim((string) $header)) : '', $values);
                    $columns = [
                        'id' => array_search(mb_strtolower(BuildCardNumberSpreadsheetAction::ID_COLUMN), $headers, true),
                        'card_number' => array_search(mb_strtolower(BuildCardNumberSpreadsheetAction::CARD_COLUMN), $headers, true),
                    ];

                    if (! in_array(false, $columns, true)) {
                        $rows ??= [];
                    }

                    continue;
                }

                // Read on to the end: leaving a sheet half-read keeps the file locked on Windows.
                if (in_array(false, $columns, true)) {
                    continue;
                }

                $cardNumber = $values[$columns['card_number']] ?? null;

                if (CardNumber::normalize($cardNumber) === null) {
                    continue;
                }

                $id = $values[$columns['id']] ?? null;
                $rows["{$sheet->getName()}, Row {$rowNumber}"] = [
                    'id' => is_scalar($id) ? mb_strtolower(trim((string) $id)) : '',
                    'card_number' => $cardNumber,
                ];
            }
        }

        $reader->close();

        return $rows;
    }

    /**
     * @param  array<int, string>  $ids  e.g. "student-12"
     * @return Collection<string, Model>
     */
    private function peopleById(array $ids, ?AttendanceDevice $device): Collection
    {
        $people = new Collection;
        $enrollments = $device ? ['deviceEnrollments' => fn ($query) => $query->active()->where('attendance_device_id', $device->id)] : [];

        foreach (BuildCardNumberSpreadsheetAction::PERSON_PREFIXES as $prefix => $model) {
            $keys = collect($ids)
                ->map(fn (string $id): ?string => preg_match("/^{$prefix}-(\d+)$/", $id, $match) ? $match[1] : null)
                ->filter()
                ->unique();

            foreach ($keys->chunk(500) as $chunk) {
                foreach ($model::query()->with(['user', 'rfidCard', ...($prefix === 'student' ? ['class'] : []), ...$enrollments])->whereKey($chunk)->get() as $person) {
                    $people->put("{$prefix}-{$person->getKey()}", $person);
                }
            }
        }

        return $people;
    }
}
