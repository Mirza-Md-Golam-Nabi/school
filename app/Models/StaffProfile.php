<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\Religion;
use App\Support\IdCardPhotoPosition;
use App\Support\StaffIdCardLayout;
use App\Traits\HasIdCardToken;
use App\Traits\HasRfidCard;
use App\Traits\LogsRelationLabels;
use App\Traits\OrdersByUserName;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class StaffProfile extends Model
{
    use HasFactory;
    use HasIdCardToken;
    use HasRfidCard;
    use LogsActivity;
    use LogsRelationLabels;
    use OrdersByUserName;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'gender',
        'date_of_birth',
        'blood_group',
        'religion',
        'nationality',
        'designation',
        'joining_date',
        'status',
        'default_school_account_id',
        'id_card_photo_position',
    ];

    protected $casts = [
        'gender' => Gender::class,
        'blood_group' => BloodGroup::class,
        'religion' => Religion::class,
        'status' => EmploymentStatus::class,
        'date_of_birth' => 'date',
        'joining_date' => 'date',
        'id_card_photo_position' => 'array',
    ];

    protected static function booted(): void
    {
        static::deleting(function (StaffProfile $profile) {
            if (! $profile->isForceDeleting()) {
                $profile->status = EmploymentStatus::Terminated;
                $profile->saveQuietly();
            }
        });

        static::restored(function (StaffProfile $profile) {
            $profile->status = EmploymentStatus::Active;
            $profile->saveQuietly();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function addresses(): MorphMany
    {
        return $this->morphMany(Address::class, 'addressable');
    }

    public function leaveApplications(): MorphMany
    {
        return $this->morphMany(LeaveApplication::class, 'applicant');
    }

    public function attendances(): MorphMany
    {
        return $this->morphMany(Attendance::class, 'attendable');
    }

    /**
     * The enroll IDs this person has on attendance devices.
     */
    public function deviceEnrollments(): MorphMany
    {
        return $this->morphMany(DeviceUser::class, 'enrollable');
    }

    public function defaultSchoolAccount(): BelongsTo
    {
        return $this->belongsTo(SchoolAccount::class, 'default_school_account_id');
    }

    public function salaryStructures(): MorphMany
    {
        return $this->morphMany(SalaryStructure::class, 'profileable');
    }

    public function salaryInvoices(): MorphMany
    {
        return $this->morphMany(SalaryInvoice::class, 'profileable');
    }

    /**
     * Staff log in to the admin panel with their email - but their card only
     * offers the login button once the school switches it on.
     */
    public function idCardLoginPanelId(): ?string
    {
        return StaffIdCardLayout::showsLoginButton() ? 'admin' : null;
    }

    public function idCardLoginIdentifier(): ?string
    {
        return $this->user?->email;
    }

    /**
     * The number printed on the staff member's ID card. The "S" prefix keeps
     * it from ever colliding with a student's or teacher's ID number.
     */
    public function idCardNumber(): string
    {
        return sprintf('S%03d%04d', SchoolSetting::schoolCode(), (int) $this->id);
    }

    /**
     * Where the staff member placed their photo inside the ID card frame.
     */
    public function idCardPhotoPosition(): IdCardPhotoPosition
    {
        return IdCardPhotoPosition::fromArray($this->id_card_photo_position);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', EmploymentStatus::Active);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['id_card_photo_position'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('staff_profile')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." staff profile \"{$this->displayName()}\".");
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'user_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(User::class, $id),
            'default_school_account_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(SchoolAccount::class, $id),
        ];
    }

    private function displayName(): string
    {
        return $this->user?->name ?? "Staff #{$this->id}";
    }
}
