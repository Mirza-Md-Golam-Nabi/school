<?php

namespace App\Enums;

use App\Models\StudentCertificate;
use App\Support\CertificateSettings;
use Filament\Support\Contracts\HasLabel;

/**
 * The text printed on a student certificate, one for each situation. The
 * {…} words are filled in by App\Support\CertificateText; a [ … ] part is
 * left out when a word inside it has no value.
 */
enum CertificateWording: string implements HasLabel
{
    case StudentshipCurrent = 'studentship_current';
    case StudentshipFormer = 'studentship_former';
    case Testimonial = 'testimonial';
    case TestimonialBoard = 'testimonial_board';

    public static function forCertificate(StudentCertificate $certificate): self
    {
        return match ($certificate->type) {
            StudentCertificateType::Studentship => $certificate->is_current_student ? self::StudentshipCurrent : self::StudentshipFormer,
            StudentCertificateType::Testimonial => $certificate->board_exam !== null ? self::TestimonialBoard : self::Testimonial,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::StudentshipCurrent => 'প্রত্যয়নপত্র - এখন পড়ে',
            self::StudentshipFormer => 'প্রত্যয়নপত্র - আগে পড়ত',
            self::Testimonial => 'প্রশংসাপত্র - স্কুলের পরীক্ষা',
            self::TestimonialBoard => 'প্রশংসাপত্র - বোর্ড পরীক্ষা',
        };
    }

    /**
     * The school's own text, else the default.
     */
    public function text(string $language): string
    {
        return CertificateSettings::wording($this, $language);
    }

    public function defaultText(string $language): string
    {
        return $language === 'en' ? $this->defaultEnglish() : $this->defaultBengali();
    }

    /**
     * The words that have a value on this paper.
     *
     * @return list<string>
     */
    public function words(): array
    {
        $student = ['name', 'relation', 'father', 'mother', 'birth_date', 'student_id', 'class', 'section', 'group', 'roll', 'session'];

        return match ($this) {
            self::StudentshipCurrent, self::StudentshipFormer => [...$student, 'purpose'],
            self::Testimonial => [...$student, 'year', 'exam', 'gpa', 'conduct'],
            self::TestimonialBoard => [...$student, 'year', 'exam', 'gpa', 'conduct', 'board', 'board_roll', 'registration_no'],
        };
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
            self::Testimonial => <<<'TEXT'
                এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {নাম}[, পিতা: {পিতা}][, মাতা: {মাতা}][, জন্ম তারিখ: {জন্মতারিখ}], স্টুডেন্ট আইডি: {আইডি}, এই প্রতিষ্ঠান থেকে {সাল} সালে {শ্রেণি} সফলভাবে উত্তীর্ণ হয়েছে।[ তার রোল নং ছিল {রোল}[, শাখা: {শাখা}][, গ্রুপ: {গ্রুপ}]।][ সে {পরীক্ষা} পরীক্ষায় জিপিএ {জিপিএ} অর্জন করেছে।]

                অধ্যয়নকালে সে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলাবিরোধী কার্যকলাপে জড়িত ছিল না। তার আচরণ ও চরিত্র {আচরণ}। আমি তার উত্তরোত্তর সাফল্য কামনা করি।
                TEXT,
            self::TestimonialBoard => <<<'TEXT'
                এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, {নাম}[, পিতা: {পিতা}][, মাতা: {মাতা}][, জন্ম তারিখ: {জন্মতারিখ}], স্টুডেন্ট আইডি: {আইডি}, এই প্রতিষ্ঠানের শিক্ষার্থী হিসেবে {সাল} সালে {বোর্ড}-এর অধীনে অনুষ্ঠিত {পরীক্ষা} পরীক্ষায়[ {গ্রুপ} গ্রুপ থেকে] জিপিএ {জিপিএ} পেয়ে উত্তীর্ণ হয়েছে।[ বোর্ড রোল নং: {বোর্ডরোল}।][ রেজিস্ট্রেশন নং: {রেজিস্ট্রেশন}।][ সেশন: {সেশন}।]

                অধ্যয়নকালে সে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলাবিরোধী কার্যকলাপে জড়িত ছিল না। তার আচরণ ও চরিত্র {আচরণ}। আমি তার উত্তরোত্তর সাফল্য কামনা করি।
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
            self::Testimonial => <<<'TEXT'
                This is to certify that {name}[, {relation} of {father}[ and {mother}]][, date of birth {birth_date}], Student ID {student_id}, successfully passed {class} from this institution in {year}.[ The student's Roll No. was {roll}[, Section {section}][, {group} group].][ The student obtained GPA {gpa} in the {exam} examination.]

                While studying here, the student was not involved in any anti-state or undisciplined activity. The student's conduct and character were {conduct}. I wish the student every success in life.
                TEXT,
            self::TestimonialBoard => <<<'TEXT'
                This is to certify that {name}[, {relation} of {father}[ and {mother}]][, date of birth {birth_date}], Student ID {student_id}, passed the {exam} examination of {year} under the {board}[ from the {group} group] as a student of this institution, obtaining GPA {gpa}.[ Board Roll No. {board_roll}.][ Registration No. {registration_no}.][ Session {session}.]

                While studying here, the student was not involved in any anti-state or undisciplined activity. The student's conduct and character were {conduct}. I wish the student every success in life.
                TEXT,
        };
    }
}
