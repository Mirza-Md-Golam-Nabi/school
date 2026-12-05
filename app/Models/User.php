<?php

namespace App\Models;

use App\Enums\UserType;
use App\Notifications\QueuedVerifyEmail;
use App\Traits\HasUserType;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'phone', 'email', 'user_type', 'avatar', 'signature', 'is_super_admin', 'is_active', 'password', 'email_verified_at', 'must_change_password', 'pin'])]
#[Hidden(['password', 'remember_token', 'pin'])]
class User extends Authenticatable implements FilamentUser, HasAvatar, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, HasUserType, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin' => 'hashed',
            'user_type' => UserType::class,
            'must_change_password' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isAdmin() || $this->isSuperAdmin() || $this->isStaff()
                || $this->hasRole('super_admin_acting') || $this->hasRole('acting_admin'),
            'teacher' => $this->isTeacher(),
            'student' => $this->isStudent(),
            default => false,
        };
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }

    /**
     * The user's signature image on the public disk, for documents they sign
     * (e.g. Received By on a payment slip) - a teacher's lives on their teacher
     * profile, an admin's or staff member's on the user.
     */
    public function documentSignaturePath(): ?string
    {
        return $this->teacherProfile?->signature ?: ($this->signature ?: null);
    }

    /**
     * Acting-admin assignments held by this user.
     */
    public function actingAdmins(): HasMany
    {
        return $this->hasMany(ActingAdmin::class);
    }

    public function noticeReads(): HasMany
    {
        return $this->hasMany(NoticeRead::class);
    }

    public function noticeTargets(): MorphMany
    {
        return $this->morphMany(NoticeTarget::class, 'targetable');
    }

    /**
     * Staff accounts are made by an admin, who also resets their password,
     * so a staff member never has to verify an email address to log in.
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->isStaff() || parent::hasVerifiedEmail();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        $storage = Storage::disk('public');

        return ($this->avatar && $storage->exists($this->avatar))
            ? $storage->url($this->avatar)
            : null;
    }
}
