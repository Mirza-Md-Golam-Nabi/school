<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\Religion;
use App\Enums\StudentStatus;
use App\Support\AcademicSession;
use App\Traits\HasAcademicSession;
use App\Traits\HasIdCardToken;
use App\Traits\HasRfidCard;
use App\Traits\LogsRelationLabels;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class StudentProfile extends Model
{
    use HasAcademicSession;
    use HasIdCardToken;
    use HasRfidCard;
    use LogsActivity;
    use LogsRelationLabels;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'name_bn',
        'photo',
        'roll_no',
        'registration_no',
        'birth_certificate_no',
        'current_class_id',
        'current_section_id',
        'current_group_id',
        'session_year',
        'batch_session_year',
        'gender',
        'date_of_birth',
        'blood_group',
        'religion',
        'nationality',
        'father_name_bn',
        'father_name',
        'father_occupation',
        'father_photo',
        'mother_name_bn',
        'mother_name',
        'mother_occupation',
        'mother_photo',
        'guardian_name',
        'guardian_relation',
        'guardian_occupation',
        'guardian_phone',
        'guardian_photo',
        'admission_date',
        'status',
    ];

    protected $casts = [
        'gender' => Gender::class,
        'blood_group' => BloodGroup::class,
        'religion' => Religion::class,
        'status' => StudentStatus::class,
        'date_of_birth' => 'date',
        'admission_date' => 'date',
        'session_year' => 'integer',
        'batch_session_year' => 'integer',
    ];

    protected static function booted(): void
    {
        // A Class 9-12 student always carries a batch session: when none was
        // given, the class's regular batch for the student's academic year.
        static::saving(function (StudentProfile $profile): void {
            if ($profile->batch_session_year !== null || $profile->session_year === null || $profile->current_class_id === null) {
                return;
            }

            $class = $profile->relationLoaded('class') && $profile->class?->id === $profile->current_class_id
                ? $profile->class
                : Classes::find($profile->current_class_id);

            if ($class?->hasBatchSession()) {
                $profile->batch_session_year = $class->batchSessionForAcademicYear($profile->session_year);
            }
        });

        // The Student ID embeds the primary key, so it can only be set once the row exists.
        static::created(function (StudentProfile $profile): void {
            if (blank($profile->student_id_no)) {
                $profile->forceFill(['student_id_no' => static::makeStudentIdNo($profile->id)])->saveQuietly();
            }
        });
    }

    /**
     * The 8-digit Student ID the student logs in with and that is printed on
     * every document: the 3-digit school code followed by the 5-digit profile id
     * (school 101, profile 25 → 10100025).
     */
    public static function makeStudentIdNo(int $profileId): string
    {
        return sprintf('%03d%05d', SchoolSetting::schoolCode(), $profileId);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(Classes::class, 'current_class_id');
    }

    public function academicSessionClassColumn(): string
    {
        return 'current_class_id';
    }

    /**
     * The student's own session as shown everywhere - the fixed batch
     * session ("2025-26") for Class 9-12, else the class's academic year.
     */
    protected function sessionLabel(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            $this->batch_session_year !== null => AcademicSession::batchLabel((int) $this->batch_session_year),
            $this->session_year === null => '',
            default => AcademicSession::label((int) $this->session_year, $this->class),
        });
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'current_section_id');
    }

    /**
     * The section and roll the student had in the exam's class: once promoted,
     * those kept in the class history. Both null when neither is known, rather
     * than the ones of another class.
     *
     * @return array{section: ?Section, roll_no: ?int}
     */
    public function sectionAndRollFor(Exam $exam): array
    {
        if ($this->current_class_id === $exam->class_id && $this->session_year === $exam->session_year) {
            return ['section' => $this->section, 'roll_no' => $this->roll_no];
        }

        $history = $this->classHistories()
            ->with('section')
            ->where('class_id', $exam->class_id)
            ->where('session_year', $exam->session_year)
            ->latest('id')
            ->first();

        return ['section' => $history?->section, 'roll_no' => $history?->roll_no];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'current_group_id');
    }

    /**
     * The father's name for a paper in English ('en') or বাংলা (anything
     * else). When only one language is recorded, that name is used for both.
     */
    public function fatherNameIn(string $language): ?string
    {
        return $this->nameIn($language, $this->father_name, $this->father_name_bn);
    }

    /**
     * The mother's name, chosen the same way as fatherNameIn().
     */
    public function motherNameIn(string $language): ?string
    {
        return $this->nameIn($language, $this->mother_name, $this->mother_name_bn);
    }

    private function nameIn(string $language, ?string $english, ?string $bangla): ?string
    {
        return ($language === 'en' ? ($english ?: $bangla) : ($bangla ?: $english)) ?: null;
    }

    public function addresses(): MorphMany
    {
        return $this->morphMany(Address::class, 'addressable');
    }

    public function attendances(): MorphMany
    {
        return $this->morphMany(Attendance::class, 'attendable');
    }

    /**
     * How a student is listed inside their own class, e.g. "Roll 1 - Rahim (A)".
     */
    public function rollLabel(): string
    {
        return "Roll {$this->roll_no} - {$this->user?->name}".($this->section ? " ({$this->section->name})" : '');
    }

    /**
     * A class's active students for a picker (id => roll label), in roll order with
     * the sections mixed - narrowed to a section or group when one is given.
     *
     * @param  Closure(Builder): mixed|null  $modifyQueryUsing
     * @return Collection<int, string>
     */
    public static function dropdownOptionsByClass(int $classId, ?int $sectionId = null, ?int $groupId = null, ?Closure $modifyQueryUsing = null): Collection
    {
        return static::query()
            ->active()
            ->with(['user', 'section'])
            ->where('current_class_id', $classId)
            ->when($sectionId, fn (Builder $query) => $query->where('current_section_id', $sectionId))
            ->when($groupId, fn (Builder $query) => $query->where('current_group_id', $groupId))
            ->tap($modifyQueryUsing ?? fn () => null)
            ->orderBy('roll_no')
            ->orderBy('current_section_id')
            ->get()
            ->toBase()
            ->mapWithKeys(fn (self $student): array => [$student->id => $student->rollLabel()]);
    }

    /**
     * The enroll IDs this person has on attendance devices.
     */
    public function deviceEnrollments(): MorphMany
    {
        return $this->morphMany(DeviceUser::class, 'enrollable');
    }

    public function feeDiscounts(): HasMany
    {
        return $this->hasMany(StudentFeeDiscount::class, 'student_id');
    }

    public function transferCertificates(): HasMany
    {
        return $this->hasMany(TransferCertificate::class, 'student_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(StudentCertificate::class, 'student_id');
    }

    public function feeInvoices(): HasMany
    {
        return $this->hasMany(StudentFeeInvoice::class, 'student_id');
    }

    /**
     * Default (অনাদায়ী) ঘোষিত মোট বকেয়া - ভর্তি/promotion/marksheet-এ সতর্কবার্তার জন্য।
     */
    public function defaultedDueAmount(): float
    {
        return (float) $this->feeInvoices()->defaulted()->sum('default_amount');
    }

    public function feePayments(): HasMany
    {
        return $this->hasMany(FeePayment::class, 'student_id');
    }

    public function classHistories(): HasMany
    {
        return $this->hasMany(StudentClassHistory::class, 'student_id');
    }

    public function optionalSubjects(): HasMany
    {
        return $this->hasMany(StudentOptionalSubject::class, 'student_id');
    }

    public function subjectExemptions(): HasMany
    {
        return $this->hasMany(StudentSubjectExemption::class, 'student_id');
    }

    /**
     * Public URL of the official photo the school uploaded for this student -
     * not the avatar the student may have set on their own account.
     */
    public function photoUrl(): ?string
    {
        $storage = Storage::disk('public');

        return ($this->photo && $storage->exists($this->photo))
            ? $storage->url($this->photo)
            : null;
    }

    /**
     * Local path of the stand-in silhouette printed when the student has no
     * photo: a girl's for a female student, a boy's for everyone else.
     */
    public function placeholderPhotoPath(): string
    {
        return public_path($this->gender === Gender::Female
            ? 'images/placeholders/student-female.svg'
            : 'images/placeholders/student-male.svg');
    }

    /**
     * Students log in to the student panel with their Student ID.
     */
    public function idCardLoginPanelId(): ?string
    {
        return 'student';
    }

    public function idCardLoginIdentifier(): ?string
    {
        return $this->student_id_no;
    }

    /**
     * The student panel's login page with this student's ID already typed in,
     * for the public pages of their marksheet, admit card, receipt and TC.
     * It carries the Student ID those pages already show, never the ID card's
     * secret token, which would let anyone print a card that verifies.
     */
    public function studentLoginUrl(): string
    {
        return Filament::getPanel('student')->getLoginUrl(['student_id' => $this->idCardNumber()]);
    }

    /**
     * The number printed and barcoded on the student's ID card: their Student
     * ID. Unlike session_year or roll no it never changes on promotion, so a
     * card stays valid for the student's whole time at the school.
     */
    public function idCardNumber(): string
    {
        // Unsaved sample students (design previews) have no id yet.
        return (string) ($this->student_id_no ?? static::makeStudentIdNo((int) $this->id));
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', StudentStatus::Active);
    }

    /**
     * The students who sit an exam: those in the exam's class for the exam's
     * session. An exam that runs past its session's end (an SSC test running
     * Dec-Mar) keeps its own batch, and the next batch promoted into the
     * class in January stays out of its marks sheets and results.
     */
    public function scopeSittingExam(Builder $query, Exam $exam): void
    {
        $query->where('current_class_id', $exam->class_id)
            ->where('session_year', $exam->session_year);
    }

    /**
     * Students of a class whose session, as the admin enters it in a form or
     * the Excel `session_year` column, is the given year - the batch session
     * for Class 9-12 (falling back to the regular batch of the academic year
     * for rows not backfilled yet), else the academic year.
     */
    public function scopeWithEnteredSession(Builder $query, Classes $class, int $enteredYear): void
    {
        if (! $class->hasBatchSession()) {
            $query->where('session_year', $enteredYear);

            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('batch_session_year', $enteredYear)
            ->orWhere(fn (Builder $query) => $query
                ->whereNull('batch_session_year')
                ->where('session_year', $enteredYear + $class->batch_year->offset())));
    }

    public function scopeFormer(Builder $query): void
    {
        $query->whereIn('status', [
            StudentStatus::Inactive,
            StudentStatus::Transferred,
            StudentStatus::Dropped,
            StudentStatus::Graduated,
        ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('student_profile')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." student profile \"{$this->displayName()}\".");
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'user_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(User::class, $id),
            'current_class_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Classes::class, $id),
            'current_section_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Section::class, $id),
            'current_group_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(Group::class, $id),
        ];
    }

    private function displayName(): string
    {
        $name = trim("{$this->user?->name} (Roll: {$this->roll_no})") ?: "Student #{$this->id}";

        if ($this->current_class_id === null) {
            return $name;
        }

        $classLabel = self::activityNameLabel(Classes::class, $this->current_class_id) ?? "Class #{$this->current_class_id}";

        return "{$name} - {$classLabel}";
    }
}
