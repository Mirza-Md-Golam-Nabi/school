<?php

namespace App\Models;

use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Enums\TransferCertificateStatus;
use App\Support\AcademicSession;
use Database\Factories\TransferCertificateFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class TransferCertificate extends Model
{
    /** @use HasFactory<TransferCertificateFactory> */
    use HasFactory;

    use LogsActivity;

    /**
     * Two characters longer than a marksheet's or receipt's code, so the
     * three can never collide on the shared /verify page.
     */
    public const VERIFICATION_CODE_LENGTH = 10;

    protected $fillable = [
        'student_id',
        'tc_no',
        'verification_code',
        'issue_date',
        'leaving_date',
        'reason',
        'reason_note',
        'conduct',
        'class_id',
        'section_id',
        'group_id',
        'roll_no',
        'session_year',
        'batch_session_year',
        'last_exam',
        'last_gpa',
        'dues_amount',
        'status',
        'previous_student_status',
        'issued_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'leaving_date' => 'date',
        'reason' => TransferCertificateReason::class,
        'conduct' => StudentConduct::class,
        'status' => TransferCertificateStatus::class,
        'previous_student_status' => StudentStatus::class,
        'last_gpa' => 'decimal:2',
        'dues_amount' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'roll_no' => 'integer',
        'session_year' => 'integer',
        'batch_session_year' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (TransferCertificate $certificate): void {
            $certificate->verification_code ??= static::newVerificationCode();
            $certificate->tc_no ??= static::nextTcNo((int) ($certificate->issue_date?->year ?? now()->year));
        });
    }

    public static function newVerificationCode(): string
    {
        $alphabet = Marksheet::VERIFICATION_CODE_ALPHABET;

        do {
            $code = collect(range(1, self::VERIFICATION_CODE_LENGTH))
                ->map(fn (): string => $alphabet[random_int(0, strlen($alphabet) - 1)])
                ->implode('');
        } while (static::query()->where('verification_code', $code)->exists());

        return $code;
    }

    /**
     * Next serial for the year: TC-2026-0001, TC-2026-0002, ...
     */
    public static function nextTcNo(int $year): string
    {
        $prefix = "TC-{$year}-";

        $last = static::query()->where('tc_no', 'like', $prefix.'%')->orderByDesc('tc_no')->value('tc_no');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public static function findByVerificationCode(string $code): ?self
    {
        $code = Marksheet::normalizeVerificationCode($code);

        if (strlen($code) !== self::VERIFICATION_CODE_LENGTH) {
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

    public function verificationUrl(): string
    {
        return route('transfer-certificates.verify', ['code' => $this->verification_code]);
    }

    public function isIssued(): bool
    {
        return $this->status === TransferCertificateStatus::Issued;
    }

    #[Scope]
    protected function issued(Builder $query): void
    {
        $query->where('status', TransferCertificateStatus::Issued);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id')->withTrashed();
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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['tc_no', 'issue_date', 'leaving_date', 'reason', 'conduct', 'dues_amount', 'status', 'cancel_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('transfer_certificate')
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => "Issued transfer certificate {$this->tc_no}.",
                default => ucfirst($eventName)." transfer certificate {$this->tc_no}.",
            });
    }
}
