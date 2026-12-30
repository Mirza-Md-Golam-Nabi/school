<?php

namespace App\Actions\Attendance;

use App\Models\AttendanceDevice;

class RecordDeviceHeartbeatAction
{
    /**
     * Records that the laptop sync program is running and whether it could reach
     * the device. The program only reports the device as reachable after a cycle
     * in which every new punch was uploaded, so that also counts as a completed
     * sync - absent-marking waits for one after school hours.
     *
     * @param  array{agent_version?: string|null, device_reachable: bool, error?: string|null}  $heartbeat
     */
    public function handle(AttendanceDevice $device, array $heartbeat): void
    {
        $reachable = (bool) $heartbeat['device_reachable'];

        $device->forceFill([
            'agent_seen_at' => now(),
            'agent_version' => $heartbeat['agent_version'] ?? $device->agent_version,
            'device_reachable' => $reachable,
            'device_error' => $reachable ? null : ($heartbeat['error'] ?? null),
            'last_synced_at' => $reachable ? now() : $device->last_synced_at,
        ])->save();
    }
}
