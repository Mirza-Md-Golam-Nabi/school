<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RecordDeviceHeartbeatAction;
use App\Http\Requests\StoreDeviceHeartbeatRequest;
use Illuminate\Http\JsonResponse;

class DeviceHeartbeatController extends Controller
{
    /**
     * Receives the sync program's "still running" signal and whether it can reach the device.
     */
    public function __invoke(StoreDeviceHeartbeatRequest $request, RecordDeviceHeartbeatAction $action): JsonResponse
    {
        $action->handle($request->attributes->get('attendance_device'), $request->validated());

        return response()->json(['ok' => true]);
    }
}
