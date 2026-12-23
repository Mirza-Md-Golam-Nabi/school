<?php

namespace App\Models;

use App\Enums\MarksheetOrientation;
use App\Traits\OrdersByStudentRoll;
use App\Traits\TracksPdfGeneration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Marksheet extends Model
{
    use OrdersByStudentRoll;
    use TracksPdfGeneration;

    public const SHOW_QR_SETTING = 'marksheet_show_qr';

    public const SHOW_RANK_SETTING = 'marksheet_show_rank';

    public const HIDE_FAILED_RANK_SETTING = 'marksheet_hide_failed_rank';

    public const TITLE_WIDTH_SETTING = 'marksheet_title_width';

    public const STUDENT_DOWNLOAD_SETTING = 'marksheet_student_download';

    /**
     * Width of the marksheet's title box (mm) when the school sets none.
     */
    public const DEFAULT_TITLE_WIDTH = 64;

    public const MIN_TITLE_WIDTH = 40;

    /**
     * The widest the centred box may be on a landscape page.
     */
    public const MAX_TITLE_WIDTH = 120;

    /**
     * Wider would push the centred box into the grade scale on a portrait page.
     */
    public const MAX_PORTRAIT_TITLE_WIDTH = 75;

    /**
     * Letters and digits that can't be mistaken for one another when read off
     * paper and typed in by hand: no 0/O, 1/I/L.
     */
    public const VERIFICATION_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const VERIFICATION_CODE_LENGTH = 8;

    protected $fillable = [
        'student_id',
        'exam_id',
        'is_generated',
        'generated_by',
        'generated_at',
        'file_path',
        'orientation',
        'file_generated_at',
        'queued_at',
        'failed_at',
    ];

    protected $casts = [
        'is_generated' => 'boolean',
        'generated_at' => 'datetime',
        'file_generated_at' => 'datetime',
        'queued_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    /**
     * Every marksheet gets its verification code once, when created.
     * Regenerating the marksheet keeps the row and so the code, so a
     * marksheet already printed still verifies.
     */
    protected static function booted(): void
    {
        static::creating(function (Marksheet $marksheet): void {
            $marksheet->verification_code ??= static::newVerificationCode();
        });
    }

    /**
     * A random code in the shared marksheet / fee slip code space, not yet
     * checked against the codes in use - newVerificationCode() does that.
     */
    public static function randomVerificationCode(): string
    {
        return collect(range(1, self::VERIFICATION_CODE_LENGTH))
            ->map(fn (): string => self::VERIFICATION_CODE_ALPHABET[random_int(0, strlen(self::VERIFICATION_CODE_ALPHABET) - 1)])
            ->implode('');
    }

    /**
     * A new, unused code - short and unambiguous so it can be typed in from
     * the printed marksheet (31^8 ≈ 850 billion codes, behind a throttle).
     */
    public static function newVerificationCode(): string
    {
        do {
            $code = self::randomVerificationCode();
        } while (
            static::query()->where('verification_code', $code)->exists()
            || FeePayment::query()->where('verification_code', $code)->exists()
        );

        return $code;
    }

    /**
     * A code as someone typed it ("k7m4-p9qx ", "K7M4 P9QX") in its stored form.
     */
    public static function normalizeVerificationCode(string $code): string
    {
        return Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function findByVerificationCode(string $code): ?self
    {
        $code = static::normalizeVerificationCode($code);

        if (strlen($code) !== self::VERIFICATION_CODE_LENGTH) {
            return null;
        }

        return static::query()->where('verification_code', $code)->first();
    }

    /**
     * The code split in two halves for print ("K7M4-P9QX"), easier to read
     * aloud and type.
     */
    public function formattedVerificationCode(): ?string
    {
        return filled($this->verification_code)
            ? implode('-', str_split($this->verification_code, (int) ceil(strlen($this->verification_code) / 2)))
            : null;
    }

    /**
     * The public page the marksheet's QR code opens, or null for a marksheet
     * without a code (e.g. an unsaved sample).
     */
    public function verificationUrl(): ?string
    {
        return filled($this->verification_code)
            ? route('marksheets.verify', ['code' => $this->verification_code])
            : null;
    }

    /**
     * Whether the school prints the verification QR code on marksheets.
     */
    public static function showsQrCode(): bool
    {
        return (bool) SchoolSetting::get(self::SHOW_QR_SETTING, '1');
    }

    /**
     * Whether the class and section rank print on marksheets and show on the
     * page their QR code opens. Off, the marksheet keeps the labels with
     * empty boxes and the verification page leaves the ranks out.
     */
    public static function showsRank(): bool
    {
        return (bool) SchoolSetting::get(self::SHOW_RANK_SETTING, '1');
    }

    /**
     * Whether a failed student's class and section rank stay off their
     * marksheet and verification page. Off unless the school switches it on.
     */
    public static function hidesFailedStudentsRank(): bool
    {
        return (bool) SchoolSetting::get(self::HIDE_FAILED_RANK_SETTING, '0');
    }

    /**
     * Whether this student's ranks print: the school shows ranks, and the
     * student passed or the school shows failed students' ranks too.
     *
     * @param  array{is_overall_fail?: bool}  $summary
     */
    public static function showsRankFor(array $summary): bool
    {
        return self::showsRank()
            && ! (self::hidesFailedStudentsRank() && ($summary['is_overall_fail'] ?? false));
    }

    /**
     * Whether students may download their own generated marksheet from the
     * student panel. On unless the school switches it off.
     */
    public static function studentsCanDownload(): bool
    {
        return (bool) SchoolSetting::get(self::STUDENT_DOWNLOAD_SETTING, '1');
    }

    /**
     * The title box's width in mm, kept within what the page layout allows:
     * on a portrait page at most MAX_PORTRAIT_TITLE_WIDTH, whatever is set.
     */
    public static function titleWidth(MarksheetOrientation $orientation = MarksheetOrientation::Landscape): int
    {
        $width = (int) SchoolSetting::get(self::TITLE_WIDTH_SETTING, (string) self::DEFAULT_TITLE_WIDTH);
        $maxWidth = $orientation === MarksheetOrientation::Portrait ? self::MAX_PORTRAIT_TITLE_WIDTH : self::MAX_TITLE_WIDTH;

        return $width > 0
            ? max(self::MIN_TITLE_WIDTH, min($maxWidth, $width))
            : self::DEFAULT_TITLE_WIDTH;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
