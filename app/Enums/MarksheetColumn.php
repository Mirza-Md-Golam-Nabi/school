<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The marks table columns of a marksheet the admin can rename or hide - in
 * Institute Settings for the whole school, on a class for that class. The
 * Subject column always prints.
 */
enum MarksheetColumn: string implements HasLabel
{
    case FullMarks = 'full_marks';
    case Written = 'written';
    case Mcq = 'mcq';
    case Practical = 'practical';
    case ExamTotal = 'exam_total';
    case Converted = 'converted';
    case PartObtained = 'part_obtained';
    case PartConverted = 'part_converted';
    case Marks = 'marks';
    case MergedTotal = 'merged_total';
    case Best = 'best';
    case Grade = 'grade';
    case GradePoint = 'grade_point';

    /**
     * The name printed when no other is set (translated for a বাংলা marksheet).
     */
    public function defaultLabel(): string
    {
        return match ($this) {
            self::FullMarks => 'Full Marks',
            self::Written => 'CQ',
            self::Mcq => 'MCQ',
            self::Practical => 'Practical',
            self::ExamTotal => 'Exam Total',
            self::Converted, self::PartConverted => 'Converted',
            self::PartObtained => 'Obtained',
            self::Marks => 'Marks',
            self::MergedTotal => 'Total',
            self::Best => 'Best',
            self::Grade => 'Grade',
            self::GradePoint => 'GP',
        };
    }

    /**
     * The settings form's name for the column, with where it prints.
     */
    public function getLabel(): string
    {
        return match ($this) {
            self::FullMarks => 'Full Marks - পূর্ণমান',
            self::Written => 'CQ - সৃজনশীল / লিখিত অংশের নম্বর',
            self::Mcq => 'MCQ - বহুনির্বাচনী অংশের নম্বর',
            self::Practical => 'Practical - ব্যবহারিক অংশের নম্বর',
            self::ExamTotal => 'Exam Total - রেজাল্ট রুলে: এই পরীক্ষার মোট (যেমন ৮০)',
            self::Converted => 'Converted - রেজাল্ট রুলে: এই পরীক্ষার রূপান্তরিত নম্বর (যেমন ৬০)',
            self::PartObtained => 'Obtained - রেজাল্ট রুলে: অন্য পরীক্ষা / অংশের আসল নম্বর',
            self::PartConverted => 'Converted - রেজাল্ট রুলে: অন্য পরীক্ষা / অংশের রূপান্তরিত নম্বর',
            self::Marks => 'Marks - বিষয়ে প্রাপ্ত নম্বর',
            self::MergedTotal => 'Total - যৌথ বিষয়ের (১ম + ২য় পত্র) মোট',
            self::Best => 'Best - বিষয়ে সর্বোচ্চ নম্বর',
            self::Grade => 'Grade',
            self::GradePoint => 'GP - গ্রেড পয়েন্ট',
        };
    }

    /**
     * Whether the column's marks have a total that can print after them
     * ("80/100" instead of "80").
     */
    public function hasOutOf(): bool
    {
        return match ($this) {
            self::ExamTotal, self::Converted, self::PartObtained, self::PartConverted => true,
            default => false,
        };
    }

    /**
     * Whether the column's marks come out of a conversion, so they can have
     * a fraction (34.4) that may print or be rounded away (34).
     */
    public function hasFractions(): bool
    {
        return match ($this) {
            self::Converted, self::PartConverted => true,
            default => false,
        };
    }

    /**
     * The marks parts entered for an exam (MCQ / CQ / Practical), keyed by
     * the part name used in the exam's subject configs.
     *
     * @return array<string, self>
     */
    public static function markParts(): array
    {
        return [
            'mcq' => self::Mcq,
            'written' => self::Written,
            'practical' => self::Practical,
        ];
    }
}
