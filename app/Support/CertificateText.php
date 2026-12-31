<?php

namespace App\Support;

use App\Enums\CertificateWording;
use App\Enums\Gender;
use App\Models\StudentCertificate;
use Illuminate\Support\Str;

/**
 * Fills in a certificate's wording with the student's details. Every {word}
 * can be written in বাংলা or English in either language's text. A [ … ] part
 * (they may be nested) is left out when a word directly inside it is empty,
 * so a student without a group or father's name leaves no gap in the sentence.
 */
class CertificateText
{
    /**
     * English word => the same word in বাংলা.
     */
    public const WORDS = [
        'name' => 'নাম',
        'relation' => 'সম্পর্ক',
        'father' => 'পিতা',
        'mother' => 'মাতা',
        'birth_date' => 'জন্মতারিখ',
        'student_id' => 'আইডি',
        'class' => 'শ্রেণি',
        'section' => 'শাখা',
        'group' => 'গ্রুপ',
        'roll' => 'রোল',
        'session' => 'সেশন',
        'purpose' => 'উদ্দেশ্য',
        'year' => 'সাল',
        'exam' => 'পরীক্ষা',
        'gpa' => 'জিপিএ',
        'conduct' => 'আচরণ',
        'board' => 'বোর্ড',
        'board_roll' => 'বোর্ডরোল',
        'registration_no' => 'রেজিস্ট্রেশন',
    ];

    /**
     * The certificate's heading and body in both languages, ready to print
     * and to keep on the certificate.
     *
     * @return array<string, array{title: string, body: string}>
     */
    public static function contentFor(StudentCertificate $certificate): array
    {
        $wording = CertificateWording::forCertificate($certificate);

        return collect(['bn', 'en'])
            ->mapWithKeys(fn (string $language): array => [$language => DocumentLocale::using($language, fn (): array => [
                'title' => $certificate->type->title($language),
                'body' => self::fill($wording->text($language), self::valuesFor($certificate)),
            ])])
            ->all();
    }

    /**
     * The text as safe HTML: everything escaped, the filled-in values bold.
     *
     * @param  array<string, ?string>  $values  keyed by the English word
     */
    public static function fill(string $text, array $values): string
    {
        // Innermost [ … ] parts first, until none is left.
        do {
            $text = (string) preg_replace_callback(
                '/\[([^\[\]]*)\]/u',
                fn (array $match): string => self::hasEmptyWord($match[1], $values) ? '' : $match[1],
                $text,
                count: $replaced,
            );
        } while ($replaced > 0);

        return (string) preg_replace_callback(
            '/\{([^{}]+)\}/u',
            function (array $match) use ($values): string {
                $word = self::wordKey($match[1]);

                // An unknown word stays as typed, so the mistake is seen.
                return $word === null ? $match[0] : '<strong>'.(e($values[$word] ?? null) ?: '-').'</strong>';
            },
            nl2br(e(trim($text)), false),
        );
    }

    /**
     * The {…} words in the text that are not among the allowed ones.
     *
     * @param  list<string>  $allowed  English words
     * @return list<string> as typed
     */
    public static function wordsNotIn(string $text, array $allowed): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $text, $matches);

        return array_values(array_unique(array_filter($matches[1], fn (string $word): bool => ! in_array(self::wordKey($word), $allowed, true))));
    }

    /**
     * @param  array<string, ?string>  $values
     */
    private static function hasEmptyWord(string $part, array $values): bool
    {
        preg_match_all('/\{([^{}]+)\}/u', $part, $matches);

        return collect($matches[1])
            ->map(self::wordKey(...))
            ->filter()
            ->contains(fn (string $word): bool => blank($values[$word] ?? null));
    }

    private static function wordKey(string $word): ?string
    {
        $word = trim($word);

        return array_key_exists($word, self::WORDS) ? $word : (array_search($word, self::WORDS, true) ?: null);
    }

    /**
     * Every word's value in the current locale.
     *
     * @return array<string, ?string>
     */
    private static function valuesFor(StudentCertificate $certificate): array
    {
        $student = $certificate->student;
        $language = app()->getLocale();
        $isEnglish = $language === 'en';
        $className = $certificate->class?->display_name;

        // "পঞ্চম" is how a class is named here; in a sentence it needs "শ্রেণি".
        if (! $isEnglish && filled($certificate->class?->name_bn) && ! preg_match('/শ্রেণি|শ্রেণী|ক্লাস/u', $className)) {
            $className .= ' শ্রেণি';
        }

        return [
            'name' => $isEnglish
                ? ($student?->user?->name ?: $student?->name_bn)
                : ($student?->name_bn ?: $student?->user?->name),
            'relation' => match ($student?->gender) {
                Gender::Male => $isEnglish ? 'son' : 'পুত্র',
                Gender::Female => $isEnglish ? 'daughter' : 'কন্যা',
                default => $isEnglish ? 'child' : 'সন্তান',
            },
            'father' => $student?->fatherNameIn($language),
            'mother' => $student?->motherNameIn($language),
            'birth_date' => self::date($student?->date_of_birth),
            'student_id' => BengaliNumber::localize((string) $student?->idCardNumber()),
            'class' => $className,
            // "Section A" and "A" both print as "A" after the word Section.
            'section' => trim((string) preg_replace('/section|শাখা|সেকশন/iu', '', (string) $certificate->section?->name)),
            'group' => $certificate->group?->display_name,
            'roll' => BengaliNumber::localize((string) $certificate->roll_no),
            'session' => BengaliNumber::localize((string) $certificate->session_label),
            'purpose' => $certificate->purpose_note ?? $certificate->purpose?->labelFor($language),
            'year' => BengaliNumber::localize((string) $certificate->passing_year),
            'exam' => $certificate->board_exam?->labelFor($language) ?? $certificate->exam_name,
            'gpa' => (float) $certificate->gpa > 0 ? BengaliNumber::localize(number_format((float) $certificate->gpa, 2)) : null,
            // "were excellent" - inside a sentence, not a table cell.
            'conduct' => Str::lower((string) $certificate->conduct?->labelFor($language)),
            'board' => $certificate->board?->labelFor($language),
            'board_roll' => BengaliNumber::localize((string) $certificate->board_roll),
            'registration_no' => BengaliNumber::localize((string) $certificate->board_registration_no),
        ];
    }

    private static function date(?\DateTimeInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return app()->getLocale() === 'en' ? $date->format('d F Y') : BengaliNumber::convert($date->format('d/m/Y'));
    }
}
