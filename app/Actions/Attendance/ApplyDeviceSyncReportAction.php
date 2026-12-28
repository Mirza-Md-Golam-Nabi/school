<?php

namespace App\Actions\Attendance;

use App\Enums\DeviceUserRemovalStatus;
use App\Models\AttendanceDevice;
use App\Models\DeviceUser;
use App\Support\CardNumber;
use Illuminate\Database\Eloquent\Collection;

class ApplyDeviceSyncReportAction
{
    public function __construct(private SaveCardNumbersAction $saveCardNumbers) {}

    /**
     * Records what the sync client found on the device: card numbers and fingerprint
     * counts of known people, deletions it carried out, the device's capacity, and any
     * users on the device this software doesn't know about (left untouched), and whether
     * the client has just cleared the device's attendance log.
     *
     * @param  array{users?: array<int, array<string, mixed>>, removed?: array<int, string>, sizes?: array<string, int|null>|null, log_cleared?: bool|null}  $report
     * @return array{updated: int, removed: int, unknown: int}
     */
    public function handle(AttendanceDevice $device, array $report): array
    {
        $roster = $device->deviceUsers()->active()->get()->keyBy('enroll_id');
        $updated = 0;
        $unknown = [];
        $unchangedIds = [];

        foreach ($report['users'] ?? [] as $reported) {
            $enrollment = $roster->get((string) $reported['enroll_id']);

            if (! $enrollment) {
                $unknown[] = [
                    'enroll_id' => (string) $reported['enroll_id'],
                    'name' => $reported['name'] ?? null,
                    'card_number' => CardNumber::normalize($reported['card_number'] ?? null),
                ];

                continue;
            }

            $enrollment->forceFill([
                'card_number' => CardNumber::normalize($reported['card_number'] ?? null),
                'fingerprint_count' => (int) ($reported['fingerprint_count'] ?? 0),
            ]);

            // Most reports change nothing but the "last seen" stamp - those
            // rows are stamped together below instead of one UPDATE each.
            if ($enrollment->isDirty()) {
                $enrollment->forceFill(['last_seen_on_device_at' => now()])->save();
            } else {
                $unchangedIds[] = $enrollment->id;
                $enrollment->forceFill(['last_seen_on_device_at' => now()])->syncOriginal();
            }

            $updated++;
        }

        foreach (array_chunk($unchangedIds, 500) as $ids) {
            DeviceUser::query()->whereKey($ids)->update(['last_seen_on_device_at' => now()]);
        }

        $this->adoptDeviceCards($roster->filter(fn (DeviceUser $enrollment): bool => $enrollment->card_number !== null));

        $removed = 0;

        foreach ($report['removed'] ?? [] as $enrollId) {
            $enrollment = $roster->get((string) $enrollId);

            // Only honour deletions that were actually scheduled.
            if ($enrollment?->removal_status === DeviceUserRemovalStatus::Queued) {
                $enrollment->markRemoved();
                $removed++;
            }
        }

        $device->forceFill([
            'reported_sizes' => $this->usedCounts($report, $device),
            'sizes_reported_at' => now(),
            'log_cleared_at' => ($report['log_cleared'] ?? false) ? now() : $device->log_cleared_at,
            'unknown_device_users' => $unknown,
        ])->save();

        return ['updated' => $updated, 'removed' => $removed, 'unknown' => count($unknown)];
    }

    /**
     * What the device is currently holding. Users, fingerprints and cards are counted
     * from the reported user list (more reliable than the device's own counters, which
     * differ between firmware versions); only the punch-record total comes from the
     * client. The capacity limits are entered by an admin, never taken from a report.
     *
     * @param  array<string, mixed>  $report
     * @return array{users: int, fingers: int, cards: int, records: int|null}
     */
    private function usedCounts(array $report, AttendanceDevice $device): array
    {
        $onDevice = collect($report['users'] ?? []);

        return [
            'users' => $onDevice->count(),
            'fingers' => (int) $onDevice->sum(fn (array $user): int => (int) ($user['fingerprint_count'] ?? 0)),
            'cards' => $onDevice->filter(fn (array $user): bool => CardNumber::normalize($user['card_number'] ?? null) !== null)->count(),
            'records' => $report['sizes']['records'] ?? ($device->reported_sizes['records'] ?? null),
        ];
    }

    /**
     * Card numbers registered on the device itself are taken over for active people
     * who never had a number in this software. Once someone has (or had) one here,
     * the software's number is the final one. A number that belongs to someone else
     * is left alone.
     *
     * @param  Collection<int, DeviceUser>  $enrollments
     */
    private function adoptDeviceCards(Collection $enrollments): void
    {
        $entries = $enrollments
            ->loadMissing('enrollable.rfidCard')
            ->filter(fn (DeviceUser $enrollment): bool => $enrollment->enrollable
                && $enrollment->enrollable->rfidCard === null
                && DeviceUser::isActivePerson($enrollment->enrollable))
            ->map(fn (DeviceUser $enrollment): array => ['person' => $enrollment->enrollable, 'card_number' => $enrollment->card_number])
            ->all();

        if ($entries !== []) {
            $this->saveCardNumbers->handle(array_diff_key($entries, $this->saveCardNumbers->errors($entries)));
        }
    }
}
