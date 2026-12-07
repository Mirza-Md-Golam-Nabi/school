<?php

namespace App\Support\Sms;

use App\Enums\Permissions\SmsPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who hears about SMS problems in the panel: active admins, super admins,
 * and anyone allowed to manage the SMS settings.
 */
class SmsAlertRecipients
{
    /**
     * @return Collection<int, User>
     */
    public static function get(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->whereHas('roles', fn (Builder $role) => $role->whereIn('name', ['admin', 'super-admin']))
                ->orWhereHas('roles.permissions', fn (Builder $permission) => $permission->where('name', SmsPermission::MANAGE_SMS_SETTINGS->value)))
            ->get();
    }
}
