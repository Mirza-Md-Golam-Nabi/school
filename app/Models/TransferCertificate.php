<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Traits\IsVerifiableCertificate;
use Database\Factories\TransferCertificateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class TransferCertificate extends Model
{
    /** @use HasFactory<TransferCertificateFactory> */
    use HasFactory;

    use IsVerifiableCertificate;
    use LogsActivity;

    /**
     * Two characters longer than a marksheet's or receipt's code, so they
     * can never collide on the shared /verify page.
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
        'status' => CertificateStatus::class,
        'previous_student_status' => StudentStatus::class,
        'last_gpa' => 'decimal:2',
        'dues_amount' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'roll_no' => 'integer',
        'session_year' => 'integer',
        'batch_session_year' => 'integer',
    ];

    public static function numberColumn(): string
    {
        return 'tc_no';
    }

    public function numberPrefix(): string
    {
        return 'TC';
    }

    public function verificationUrl(): string
    {
        return route('transfer-certificates.verify', ['code' => $this->verification_code]);
    }

    /**
     * What the public verification page shows - only details printed on the
     * certificate itself: no contact details, no fees.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    public function verificationDetails(): array
    {
        return [
            ['TC নং', $this->tc_no],
            ['শিক্ষার্থীর নাম', $this->student?->user?->name],
            ['পিতার নাম', $this->student?->fatherNameIn('en')],
            ['স্টুডেন্ট আইডি', $this->student?->idCardNumber()],
            ['সর্বশেষ শ্রেণি', $this->class?->name],
            ['রোল নং', $this->roll_no],
            ['সেশন', $this->session_label],
            ['দেওয়ার তারিখ', $this->issue_date?->format('d/m/Y')],
            ['প্রতিষ্ঠান ত্যাগের তারিখ', $this->leaving_date?->format('d/m/Y')],
        ];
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
