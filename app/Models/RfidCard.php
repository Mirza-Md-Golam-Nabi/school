<?php

namespace App\Models;

use Database\Factories\RfidCardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The RFID card a student, teacher or staff member punches with. The number
 * here is the final one: attendance devices receive it through the sync plan.
 *
 * A row whose card_number is null means an admin cleared the number on purpose,
 * so the number still stored on a device is not taken over again. No row at all
 * means the person never had a number here.
 */
class RfidCard extends Model
{
    /** @use HasFactory<RfidCardFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'holder_type',
        'holder_id',
        'card_number',
    ];

    /**
     * The StudentProfile / TeacherProfile / StaffProfile that carries this card.
     */
    public function holder(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    /**
     * Whether the card may be handed to someone else: its holder has left and is
     * no longer on any attendance device.
     */
    public function isReleasable(): bool
    {
        $holder = $this->holder;

        if (! $holder) {
            return true;
        }

        return ! DeviceUser::isActivePerson($holder)
            && $holder->deviceEnrollments()->active()->doesntExist();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('rfid_card')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName).' card number of '
                .($this->holder ? DeviceUser::describePerson($this->holder) : 'a deleted profile').'.');
    }
}
