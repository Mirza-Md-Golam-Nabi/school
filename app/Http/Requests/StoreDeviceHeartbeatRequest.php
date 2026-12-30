<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDeviceHeartbeatRequest extends FormRequest
{
    /**
     * The device is authenticated by the auth.device middleware before this runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'agent_version' => ['nullable', 'string', 'max:20'],
            'device_reachable' => ['required', 'boolean'],
            'error' => ['nullable', 'string', 'max:255'],
        ];
    }
}
