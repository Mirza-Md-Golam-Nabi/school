<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * What the laptop sync program last said about itself and the device.
 */
enum DeviceAgentStatus: string implements HasColor, HasLabel
{
    case Online = 'online';
    case DeviceUnreachable = 'device_unreachable';
    case AgentOffline = 'agent_offline';
    case NeverReported = 'never_reported';

    public function getLabel(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::DeviceUnreachable => 'Device unreachable',
            self::AgentOffline => 'Program offline',
            self::NeverReported => 'No report yet',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Online => 'success',
            self::DeviceUnreachable, self::AgentOffline => 'danger',
            self::NeverReported => 'gray',
        };
    }
}
