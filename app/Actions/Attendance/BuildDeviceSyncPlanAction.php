<?php

namespace App\Actions\Attendance;

use App\Models\AttendanceDevice;
use App\Models\DeviceUser;
use App\Models\RfidCard;
use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Support\CardNumber;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class BuildDeviceSyncPlanAction
{
    /**
     * Longest name the device can display.
     */
    private const DEVICE_NAME_LENGTH = 24;

    /**
     * What the sync client should make the device look like:
     *  - "users": everyone who belongs on the device right now (including people whose
     *    removal is still waiting out its grace period or for approval), with the card
     *    number the device should hold. "card_is_final" says whether that number is
     *    the software's decision: then the device must hold exactly it, and null means
     *    "no card" (removed here, or handed to someone else). Otherwise it is only what
     *    the device last reported, and the client must not take a card away for it.
     *  - "remove": people the client should now delete from the device - an explicit
     *    list, never "whoever is missing from users", so a bad response can't wipe it.
     *  - "log_retention_days": once the oldest punch record on the device is older than
     *    this, the client uploads everything and clears the device's attendance log (the
     *    device can only clear all of it). Null means the log is never cleared.
     *  - "server_time": the server's current wall-clock time in the school's timezone, so
     *    the client sets the device clock from it rather than from the laptop's clock.
     *
     * @return array{users: array<int, array{enroll_id: string, name: string, card_number: string|null, card_is_final: bool}>, remove: array<int, string>, log_retention_days: int|null, server_time: string}
     */
    public function handle(AttendanceDevice $device): array
    {
        $enrollments = $device->deviceUsers()
            ->active()
            ->with(['enrollable' => fn (MorphTo $morph) => $morph->withTrashed()->morphWith([
                StudentProfile::class => ['user', 'rfidCard'],
                TeacherProfile::class => ['user', 'rfidCard'],
                StaffProfile::class => ['user', 'rfidCard'],
            ])])
            ->orderBy('id')
            ->get();

        $removeIds = $device->deviceUsers()
            ->readyForRemoval()
            ->orderBy('removal_due_at')
            ->limit(config('attendance.max_removals_per_sync'))
            ->pluck('enroll_id');

        // Whose numbers are saved here: a card given to someone else in the software
        // must not also be sent for the person the device still has it under.
        $savedNumbers = RfidCard::query()->whereNotNull('card_number')->pluck('card_number')->flip();

        return [
            'users' => $enrollments
                ->reject(fn (DeviceUser $enrollment): bool => $removeIds->contains($enrollment->enroll_id))
                ->map(fn (DeviceUser $enrollment): array => [
                    'enroll_id' => $enrollment->enroll_id,
                    'name' => $this->deviceName($enrollment),
                    ...$this->card($enrollment, $savedNumbers),
                ])
                ->values()
                ->all(),
            'remove' => $removeIds->values()->all(),
            'log_retention_days' => $device->log_retention_days,
            'server_time' => now()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * The card the device should hold for this person, and whether that is the
     * software's final word (see handle()).
     *
     * @param  Collection<string, int>  $savedNumbers
     * @return array{card_number: string|null, card_is_final: bool}
     */
    private function card(DeviceUser $enrollment, Collection $savedNumbers): array
    {
        $number = $enrollment->expectedCardNumber();

        if ($enrollment->enrollable?->rfidCard !== null) {
            return ['card_number' => $number, 'card_is_final' => true];
        }

        if ($savedNumbers->has(CardNumber::normalize($number) ?? '')) {
            return ['card_number' => null, 'card_is_final' => true];
        }

        return ['card_number' => $number, 'card_is_final' => false];
    }

    /**
     * The K40 shows short, plain-ASCII names, so Bengali names are transliterated.
     */
    private function deviceName(DeviceUser $enrollment): string
    {
        $name = Str::of((string) $enrollment->enrollable?->user?->name)
            ->ascii()
            ->replaceMatches('/[^A-Za-z0-9 .\-]/', '')
            ->squish()
            ->limit(self::DEVICE_NAME_LENGTH, '')
            ->trim()
            ->toString();

        return $name !== '' ? $name : "ID {$enrollment->enroll_id}";
    }
}
