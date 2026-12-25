<?php

namespace App\Traits;

use App\Enums\CertificateStatus;
use App\Models\Classes;
use App\Models\Group;
use App\Models\Marksheet;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\AcademicSession;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * A certificate given to a student (transfer certificate, studentship
 * certificate, testimonial): a yearly serial number, a verification code for
 * its QR, the student's class as it was on the day, and cancelling.
 *
 * The model sets VERIFICATION_CODE_LENGTH - different for every table, so the
 * codes can never collide on the shared /verify page.
 */
trait IsVerifiableCertificate
{
    /**
     * The column holding the printed number.
     */
    abstract public static function numberColumn(): string;

    /**
     * What the number starts with, e.g. "TC".
     */
    abstract public function numberPrefix(): string;

    /**
     * The public page the certificate's QR code opens.
     */
    abstract public function verificationUrl(): string;

    protected static function bootIsVerifiableCertificate(): void
    {
        static::creating(function (self $certificate): void {
            $certificate->verification_code ??= static::newVerificationCode();
            $certificate->{static::numberColumn()} ??= static::nextNumber(
                $certificate->numberPrefix(),
                (int) ($certificate->issue_date?->year ?? now()->year),
            );
        });
    }

    public static function newVerificationCode(): string
    {
        $alphabet = Marksheet::VERIFICATION_CODE_ALPHABET;

        do {
            $code = collect(range(1, static::VERIFICATION_CODE_LENGTH))
                ->map(fn (): string => $alphabet[random_int(0, strlen($alphabet) - 1)])
                ->implode('');
        } while (static::query()->where('verification_code', $code)->exists());

        return $code;
    }

    /**
     * Next serial for the year: TC-2026-0001, TC-2026-0002, ...
     */
    public static function nextNumber(string $prefix, int $year): string
    {
        $prefix = "{$prefix}-{$year}-";

        $last = static::query()->where(static::numberColumn(), 'like', $prefix.'%')->latest('id')->value(static::numberColumn());
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public static function findByVerificationCode(string $code): ?self
    {
        $code = Marksheet::normalizeVerificationCode($code);

        if (strlen($code) !== static::VERIFICATION_CODE_LENGTH) {
            return null;
        }

        return static::query()->where('verification_code', $code)->first();
    }

    /**
     * "K7M4P-9QXAB" - easier to read aloud and type.
     */
    public function formattedVerificationCode(): string
    {
        return implode('-', str_split($this->verification_code, (int) ceil(strlen($this->verification_code) / 2)));
    }

    public function isIssued(): bool
    {
        return $this->status === CertificateStatus::Issued;
    }

    /**
     * Marks the certificate as cancelled; its verification page says so from then on.
     */
    public function cancel(string $reason, User $cancelledBy): void
    {
        $reason = trim($reason);

        if (! $this->isIssued()) {
            throw ValidationException::withMessages(['cancel_reason' => 'এটি আগেই বাতিল করা হয়েছে।']);
        }

        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'বাতিলের কারণ লিখতে হবে।']);
        }

        $this->update([
            'status' => CertificateStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $cancelledBy->id,
            'cancel_reason' => $reason,
        ]);
    }

    #[Scope]
    protected function issued(Builder $query): void
    {
        $query->where('status', CertificateStatus::Issued);
    }

    /**
     * The student's session as printed on the certificate - the fixed batch
     * session ("2025-26") for Class 9-12, else the class's academic year.
     */
    protected function sessionLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => match (true) {
            $this->batch_session_year !== null => AcademicSession::batchLabel((int) $this->batch_session_year),
            $this->session_year === null => null,
            default => AcademicSession::label((int) $this->session_year, $this->class),
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id')->withTrashed();
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
