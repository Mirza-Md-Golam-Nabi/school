<?php

namespace App\Enums;

use App\Models\StudentCertificate;

/**
 * The text printed on a student certificate, one for each situation. The
 * {…} words are filled in by App\Support\CertificateText; a [ … ] part is
 * left out when a word inside it has no value.
 */
enum CertificateWording: string
{
    case StudentshipCurrent = 'studentship_current';
    case StudentshipFormer = 'studentship_former';

    public static function forCertificate(StudentCertificate $certificate): self
    {
        return match ($certificate->type) {
            StudentCertificateType::Studentship => $certificate->is_current_student ? self::StudentshipCurrent : self::StudentshipFormer,
        };
    }

    public function text(string $language): string
    {
        return $language === 'en' ? $this->defaultEnglish() : $this->defaultBengali();
    }

    private function defaultBengali(): string
    {
        return match ($this) {
            self::StudentshipCurrent => <<<'TEXT'
                এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {নাম}[, পিতা: {পিতা}][, মাতা: {মাতা}][, জন্ম তারিখ: {জন্মতারিখ}], স্টুডেন্ট আইডি: {আইডি}, এই প্রতিষ্ঠানের একজন নিয়মিত শিক্ষার্থী। সে বর্তমানে {শ্রেণি}[, শাখা: {শাখা}][, গ্রুপ: {গ্রুপ}][, রোল নং: {রোল}][, সেশন: {সেশন}]-এ অধ্যয়নরত।

                আমার জানামতে সে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলাবিরোধী কার্যকলাপে জড়িত নয়।[ {উদ্দেশ্য}-এর জন্য এই প্রত্যয়নপত্র দেওয়া হলো।]

                আমি তার উত্তরোত্তর সাফল্য কামনা করি।
                TEXT,
            self::StudentshipFormer => <<<'TEXT'
                এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {নাম}[, পিতা: {পিতা}][, মাতা: {মাতা}][, জন্ম তারিখ: {জন্মতারিখ}], স্টুডেন্ট আইডি: {আইডি}, এই প্রতিষ্ঠানের একজন শিক্ষার্থী ছিল। সে সর্বশেষ {শ্রেণি}[, শাখা: {শাখা}][, গ্রুপ: {গ্রুপ}][, রোল নং: {রোল}][, সেশন: {সেশন}]-এ অধ্যয়ন করেছে।

                আমার জানামতে অধ্যয়নকালে সে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলাবিরোধী কার্যকলাপে জড়িত ছিল না।[ {উদ্দেশ্য}-এর জন্য এই প্রত্যয়নপত্র দেওয়া হলো।]

                আমি তার উত্তরোত্তর সাফল্য কামনা করি।
                TEXT,
        };
    }

    private function defaultEnglish(): string
    {
        return match ($this) {
            self::StudentshipCurrent => <<<'TEXT'
                This is to certify that {name}[, {relation} of {father}[ and {mother}]][, date of birth {birth_date}], Student ID {student_id}, is a regular student of this institution, presently studying in {class}[, Section {section}][, {group} group][, Roll No. {roll}][, Session {session}].

                To the best of my knowledge, the student is not involved in any anti-state or undisciplined activity.[ This certificate is issued for the purpose of {purpose}.]

                I wish the student every success in life.
                TEXT,
            self::StudentshipFormer => <<<'TEXT'
                This is to certify that {name}[, {relation} of {father}[ and {mother}]][, date of birth {birth_date}], Student ID {student_id}, was a student of this institution and last studied in {class}[, Section {section}][, {group} group][, Roll No. {roll}][, Session {session}].

                To the best of my knowledge, the student was not involved in any anti-state or undisciplined activity while studying here.[ This certificate is issued for the purpose of {purpose}.]

                I wish the student every success in life.
                TEXT,
        };
    }
}
