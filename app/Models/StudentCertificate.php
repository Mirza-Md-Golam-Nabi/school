<?php

namespace App\Models;

use App\Enums\BoardExam;
use App\Enums\CertificatePurpose;
use App\Enums\CertificateStatus;
use App\Enums\EducationBoard;
use App\Enums\StudentCertificateType;
use App\Enums\StudentConduct;
use App\Traits\IsVerifiableCertificate;
use Database\Factories\StudentCertificateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A certificate that leaves the student's status alone. Its text is kept as
 * it was printed on the day, so a reprint never changes.
 */
class StudentCertificate extends Model
{
    /** @use HasFactory<StudentCertificateFactory> */
    use HasFactory;

    use IsVerifiableCertificate;
    use LogsActivity;

    /**
     * Longer than a marksheet's, receipt's (8) or transfer certificate's (10)
     * code, so they can never collide on the shared /verify page.
     */
    public const VERIFICATION_CODE_LENGTH = 12;

    protected $fillable = [
        'student_id',
        'type',
        'certificate_no',
        'verification_code',
        'issue_date',
        'purpose',
        'purpose_note',
        'is_current_student',
        'class_id',
        'section_id',
        'group_id',
        'roll_no',
        'session_year',
        'batch_session_year',
        'passing_year',
        'exam_name',
        'gpa',
        'conduct',
        'board_exam',
        'board',
        'board_roll',
        'board_registration_no',
        'student_name',
        'father_name',
        'content',
        'status',
        'issued_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'type' => StudentCertificateType::class,
        'issue_date' => 'date',
        'purpose' => CertificatePurpose::class,
        'is_current_student' => 'boolean',
        'content' => 'array',
        'status' => CertificateStatus::class,
        'cancelled_at' => 'datetime',
        'roll_no' => 'integer',
        'session_year' => 'integer',
        'batch_session_year' => 'integer',
        'passing_year' => 'integer',
        'gpa' => 'decimal:2',
        'conduct' => StudentConduct::class,
        'board_exam' => BoardExam::class,
        'board' => EducationBoard::class,
    ];

    public static function numberColumn(): string
    {
        return 'certificate_no';
    }

    public function numberPrefix(): string
    {
        return $this->type->numberPrefix();
    }

    public function verificationUrl(): string
    {
        return route('student-certificates.verify', ['code' => $this->verification_code]);
    }

    /**
     * What the public verification page shows - only details printed on the
     * certificate itself.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    public function verificationDetails(): array
    {
        return [
            ['নং', $this->certificate_no],
            ['শিক্ষার্থীর নাম', $this->student_name],
            ['পিতার নাম', $this->father_name],
            ['স্টুডেন্ট আইডি', $this->student?->idCardNumber()],
            ['শ্রেণি', $this->class?->name],
            ['রোল নং', $this->roll_no],
            ['সেশন', $this->session_label],
            ['পরীক্ষা', $this->board_exam?->labelFor('en') ?? $this->exam_name],
            ['বোর্ড', $this->board?->labelFor('en')],
            ['পাসের সাল', $this->passing_year],
            ['জিপিএ', (float) $this->gpa > 0 ? $this->gpa : null],
            ['দেওয়ার তারিখ', $this->issue_date?->format('d/m/Y')],
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'certificate_no', 'issue_date', 'purpose', 'purpose_note', 'gpa', 'status', 'cancel_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('student_certificate')
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => "Issued certificate {$this->certificate_no}.",
                default => ucfirst($eventName)." certificate {$this->certificate_no}.",
            });
    }
}
