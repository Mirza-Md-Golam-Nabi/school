<?php

namespace App\Models;

use App\Enums\AttendanceDeviceDriver;
use App\Enums\DeviceAgentStatus;
use Database\Factories\AttendanceDeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class AttendanceDevice extends Model
{
    /** @use HasFactory<AttendanceDeviceFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'name',
        'serial_number',
        'driver',
        'api_token_hash',
        'is_active',
        'user_capacity',
        'fingerprint_capacity',
        'card_capacity',
        'record_capacity',
        'log_retention_days',
        'last_synced_at',
        'reported_sizes',
        'sizes_reported_at',
        'log_cleared_at',
        'unknown_device_users',
        'agent_seen_at',
        'agent_version',
        'device_reachable',
        'device_error',
    ];

    protected $hidden = ['api_token_hash'];

    protected $casts = [
        'driver' => AttendanceDeviceDriver::class,
        'is_active' => 'boolean',
        'user_capacity' => 'integer',
        'fingerprint_capacity' => 'integer',
        'card_capacity' => 'integer',
        'record_capacity' => 'integer',
        'log_retention_days' => 'integer',
        'last_synced_at' => 'datetime',
        'reported_sizes' => 'array',
        'sizes_reported_at' => 'datetime',
        'log_cleared_at' => 'datetime',
        'unknown_device_users' => 'array',
        'agent_seen_at' => 'datetime',
        'device_reachable' => 'boolean',
    ];

    /**
     * A device or sync program that hasn't reported for this long is likely
     * offline (laptop off, program stopped, no internet).
     */
    public const STALE_AFTER_MINUTES = 30;

    /**
     * Enroll IDs are numeric and only ever count up - removed enrollments still count,
     * so an ID is never handed to a second person.
     */
    public function nextFreeEnrollId(): int
    {
        $highest = $this->deviceUsers()
            ->pluck('enroll_id')
            ->filter(fn (string $enrollId): bool => ctype_digit($enrollId))
            ->map(fn (string $enrollId): int => (int) $enrollId)
            ->max();

        return ($highest ?? 0) + 1;
    }

    /**
     * Device store => the column holding its capacity limit, which an admin copies
     * from the device's Device Capacity screen (never hardcoded).
     *
     * @var array<string, string>
     */
    public const CAPACITY_COLUMNS = [
        'users' => 'user_capacity',
        'fingers' => 'fingerprint_capacity',
        'cards' => 'card_capacity',
        'records' => 'record_capacity',
    ];

    /**
     * How full one of the device's stores is: the used count comes from the last
     * sync report, the limit from the capacity entered on the device. Null until
     * the device has reported; the limit (and percent) stay null until an admin
     * enters that capacity.
     *
     * @param  'users'|'fingers'|'cards'|'records'  $store
     * @return array{used: int, limit: int|null, percent: int|null}|null
     */
    public function usageOf(string $store): ?array
    {
        $used = $this->reported_sizes[$store] ?? null;

        if ($used === null) {
            return null;
        }

        $limit = $this->{self::CAPACITY_COLUMNS[$store]};

        return [
            'used' => (int) $used,
            'limit' => $limit ? (int) $limit : null,
            'percent' => $limit ? (int) round($used / $limit * 100) : null,
        ];
    }

    /**
     * One-line capacity report, e.g. "Users 320/1000 (32%) · Fingerprints 610/3000 (20%)".
     */
    public function capacitySummary(): ?string
    {
        $labels = ['users' => 'Users', 'fingers' => 'Fingerprints', 'cards' => 'Cards', 'records' => 'Records'];

        $parts = collect($labels)
            ->map(function (string $label, string $store): ?string {
                $usage = $this->usageOf($store);

                return match (true) {
                    $usage === null => null,
                    $usage['limit'] === null => "{$label} {$usage['used']}",
                    default => "{$label} {$usage['used']}/{$usage['limit']} ({$usage['percent']}%)",
                };
            })
            ->filter();

        if ($parts->isEmpty()) {
            return null;
        }

        return $parts->implode(' · ').' - reported '.$this->sizes_reported_at?->diffForHumans();
    }

    /**
     * The sync program's state from its last heartbeat: offline when it has gone
     * quiet, otherwise whether it could reach the device.
     */
    public function agentStatus(): DeviceAgentStatus
    {
        return match (true) {
            $this->agent_seen_at === null => DeviceAgentStatus::NeverReported,
            $this->agent_seen_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES)) => DeviceAgentStatus::AgentOffline,
            $this->device_reachable === false => DeviceAgentStatus::DeviceUnreachable,
            default => DeviceAgentStatus::Online,
        };
    }

    public function deviceUsers(): HasMany
    {
        return $this->hasMany(DeviceUser::class);
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findActiveByToken(string $token): ?self
    {
        return static::query()
            ->where('api_token_hash', static::hashToken($token))
            ->where('is_active', true)
            ->first();
    }

    /**
     * Issues a fresh API token, stores only its hash and returns the plain
     * token - it can never be retrieved again, so the caller must show it once.
     */
    public function rotateToken(): string
    {
        $token = Str::random(48);

        $this->forceFill(['api_token_hash' => static::hashToken($token)])->save();

        return $token;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'serial_number', 'driver', 'is_active', 'log_retention_days'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('attendance_device')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." attendance device \"{$this->name}\".");
    }
}
