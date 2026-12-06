<?php

namespace App\Support;

/**
 * Centralized default subject list per level (primary/secondary/college),
 * shared by the `create:subject` artisan command and any seeder that needs
 * the same data - so the two never drift out of sync.
 */
class SubjectDefinitions
{
    /**
     * The general subjects for the primary level (Class 1-5).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function primary(): array
    {
        return [
            [
                'name' => 'Bangla',
                'name_bn' => 'বাংলা',
                'code' => 'PRI-BAN',
            ],
            [
                'name' => 'English',
                'name_bn' => 'ইংরেজি',
                'code' => 'PRI-ENG',
            ],
            [
                'name' => 'Mathematics',
                'name_bn' => 'গণিত',
                'code' => 'PRI-MAT',
            ],
            [
                'name' => 'Bangladesh and Global Studies',
                'name_bn' => 'বাংলাদেশ ও বিশ্বপরিচয়',
                'code' => 'PRI-BGS',
            ],
            [
                'name' => 'Science',
                'name_bn' => 'বিজ্ঞান',
                'code' => 'PRI-SCI',
            ],
            [
                'name' => 'Religious Studies',
                'name_bn' => 'ধর্ম শিক্ষা',
                'code' => 'PRI-REL',
            ],
        ];
    }

    /**
     * The subjects for the secondary level (Class 6-10 / SSC) - this
     * includes the subjects compulsory for every student, plus the optional
     * subjects for the Science/Humanities/Business Studies groups. Which
     * subject is compulsory or optional for a given class/group is assigned
     * later from that class's Subjects tab - this only lists the Subject
     * records themselves.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function secondary(): array
    {
        return [
            // Compulsory for every student, every group.
            // Bangla/Mathematics/Religious Studies/etc: MCQ + Creative (CQ), no practical.
            [
                'name' => 'Bangla 1st Paper',
                'name_bn' => 'বাংলা ১ম পত্র',
                'code' => 'SEC-BAN1',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Bangla 2nd Paper',
                'name_bn' => 'বাংলা ২য় পত্র',
                'code' => 'SEC-BAN2',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Mathematics',
                'name_bn' => 'গণিত',
                'code' => 'SEC-MAT',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Religious Studies',
                'name_bn' => 'ধর্ম শিক্ষা',
                'code' => 'SEC-REL',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            // English: fully written, no MCQ and no practical.
            [
                'name' => 'English 1st Paper',
                'name_bn' => 'ইংরেজি ১ম পত্র',
                'code' => 'SEC-ENG1',
                'has_written' => true,
                'has_mcq' => false,
                'has_practical' => false,
            ],
            [
                'name' => 'English 2nd Paper',
                'name_bn' => 'ইংরেজি ২য় পত্র',
                'code' => 'SEC-ENG2',
                'has_written' => true,
                'has_mcq' => false,
                'has_practical' => false,
            ],
            // ICT: MCQ + practical only, no creative/written part.
            [
                'name' => 'Information & Communication Technology',
                'name_bn' => 'তথ্য ও যোগাযোগ প্রযুক্তি',
                'code' => 'SEC-ICT',
                'has_written' => false,
                'has_mcq' => true,
                'has_practical' => true,
            ],

            // Science group (optional) - compulsory subjects.
            [
                'name' => 'Physics',
                'name_bn' => 'পদার্থবিজ্ঞান',
                'code' => 'SEC-PHY',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Chemistry',
                'name_bn' => 'রসায়ন',
                'code' => 'SEC-CHE',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Bangladesh and Global Studies',
                'name_bn' => 'বাংলাদেশ ও বিশ্বপরিচয়',
                'code' => 'SEC-BGS',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            // Science group - one taken as Main, the other as 4th subject (or swapped for Agricultural Education/Home Science).
            [
                'name' => 'Biology',
                'name_bn' => 'জীববিজ্ঞান',
                'code' => 'SEC-BIO',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Higher Mathematics',
                'name_bn' => 'উচ্চতর গণিত',
                'code' => 'SEC-HMT',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],

            // Business Studies group (optional) - compulsory subjects.
            [
                'name' => 'Accounting',
                'name_bn' => 'হিসাববিজ্ঞান',
                'code' => 'SEC-ACC',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Business Entrepreneurship',
                'name_bn' => 'ব্যবসায় উদ্যোগ',
                'code' => 'SEC-BEN',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Finance and Banking',
                'name_bn' => 'ফিন্যান্স ও ব্যাংকিং',
                'code' => 'SEC-FIB',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],

            // Humanities group (optional) - compulsory subjects.
            [
                'name' => 'History of Bangladesh and World Civilization',
                'name_bn' => 'বাংলাদেশের ইতিহাস ও বিশ্বসভ্যতা',
                'code' => 'SEC-HIS',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Civics and Citizenship',
                'name_bn' => 'পৌরনীতি ও নাগরিকতা',
                'code' => 'SEC-CIV',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Geography and Environment',
                'name_bn' => 'ভূগোল ও পরিবেশ',
                'code' => 'SEC-GEO',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],

            // Shared compulsory subject for Business Studies and Humanities groups only.
            [
                'name' => 'General Science',
                'name_bn' => 'সাধারণ বিজ্ঞান',
                'code' => 'SEC-GSC',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],

            // 4th subject options. Agricultural Education/Home Science are open to every
            // group; Economics is a 4th-subject choice for Business Studies/Humanities only.
            [
                'name' => 'Agricultural Education',
                'name_bn' => 'কৃষিশিক্ষা',
                'code' => 'SEC-AGR',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Home Science',
                'name_bn' => 'গার্হস্থ্য বিজ্ঞান',
                'code' => 'SEC-HSC',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Economics',
                'name_bn' => 'অর্থনীতি',
                'code' => 'SEC-ECO',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
        ];
    }

    /**
     * The subjects for the college level (Class 11-12 / HSC), with the
     * board subject codes on each paper. Every main subject (Physics) comes
     * right before its papers (Physics 1st / 2nd Paper); a paper's
     * `paper_of` names that main subject, which is saved as the paper's
     * parent_subject_id ("Paper Of") - Bangla and English papers too. ICT
     * is a single subject with no papers.
     *
     * @return array<int, array{name: string, name_bn: string, code?: string, paper_of?: string, has_written: bool, has_mcq: bool, has_practical: bool}>
     */
    public static function college(): array
    {
        return [
            [
                'name' => 'Bangla',
                'name_bn' => 'বাংলা',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Bangla 1st Paper',
                'name_bn' => 'বাংলা ১ম পত্র',
                'code' => '101',
                'paper_of' => 'Bangla',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Bangla 2nd Paper',
                'name_bn' => 'বাংলা ২য় পত্র',
                'code' => '102',
                'paper_of' => 'Bangla',
                'has_written' => true,
                'has_mcq' => false,
                'has_practical' => false,
            ],
            [
                'name' => 'English',
                'name_bn' => 'ইংরেজি',
                'has_written' => true,
                'has_mcq' => false,
                'has_practical' => false,
            ],
            [
                'name' => 'English 1st Paper',
                'name_bn' => 'ইংরেজি ১ম পত্র',
                'code' => '107',
                'paper_of' => 'English',
                'has_written' => true,
                'has_mcq' => false,
                'has_practical' => false,
            ],
            [
                'name' => 'English 2nd Paper',
                'name_bn' => 'ইংরেজি ২য় পত্র',
                'code' => '108',
                'paper_of' => 'English',
                'has_written' => true,
                'has_mcq' => false,
                'has_practical' => false,
            ],
            [
                'name' => 'Economics',
                'name_bn' => 'অর্থনীতি',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Economics 1st Paper',
                'name_bn' => 'অর্থনীতি ১ম পত্র',
                'code' => '109',
                'paper_of' => 'Economics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Economics 2nd Paper',
                'name_bn' => 'অর্থনীতি ২য় পত্র',
                'code' => '110',
                'paper_of' => 'Economics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Sociology',
                'name_bn' => 'সমাজবিজ্ঞান',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Sociology 1st Paper',
                'name_bn' => 'সমাজবিজ্ঞান ১ম পত্র',
                'code' => '117',
                'paper_of' => 'Sociology',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Sociology 2nd Paper',
                'name_bn' => 'সমাজবিজ্ঞান ২য় পত্র',
                'code' => '118',
                'paper_of' => 'Sociology',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Logic',
                'name_bn' => 'যুক্তিবিদ্যা',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Logic 1st Paper',
                'name_bn' => 'যুক্তিবিদ্যা ১ম পত্র',
                'code' => '121',
                'paper_of' => 'Logic',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Logic 2nd Paper',
                'name_bn' => 'যুক্তিবিদ্যা ২য় পত্র',
                'code' => '122',
                'paper_of' => 'Logic',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Geography',
                'name_bn' => 'ভূগোল',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Geography 1st Paper',
                'name_bn' => 'ভূগোল ১ম পত্র',
                'code' => '125',
                'paper_of' => 'Geography',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Geography 2nd Paper',
                'name_bn' => 'ভূগোল ২য় পত্র',
                'code' => '126',
                'paper_of' => 'Geography',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Statistics',
                'name_bn' => 'পরিসংখ্যান',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Statistics 1st Paper',
                'name_bn' => 'পরিসংখ্যান ১ম পত্র',
                'code' => '129',
                'paper_of' => 'Statistics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Statistics 2nd Paper',
                'name_bn' => 'পরিসংখ্যান ২য় পত্র',
                'code' => '130',
                'paper_of' => 'Statistics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Physics',
                'name_bn' => 'পদার্থবিজ্ঞান',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Physics 1st Paper',
                'name_bn' => 'পদার্থবিজ্ঞান ১ম পত্র',
                'code' => '174',
                'paper_of' => 'Physics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Physics 2nd Paper',
                'name_bn' => 'পদার্থবিজ্ঞান ২য় পত্র',
                'code' => '175',
                'paper_of' => 'Physics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Chemistry',
                'name_bn' => 'রসায়ন',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Chemistry 1st Paper',
                'name_bn' => 'রসায়ন ১ম পত্র',
                'code' => '176',
                'paper_of' => 'Chemistry',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Chemistry 2nd Paper',
                'name_bn' => 'রসায়ন ২য় পত্র',
                'code' => '177',
                'paper_of' => 'Chemistry',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Biology',
                'name_bn' => 'জীববিজ্ঞান',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Biology 1st Paper',
                'name_bn' => 'জীববিজ্ঞান ১ম পত্র',
                'code' => '178',
                'paper_of' => 'Biology',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Biology 2nd Paper',
                'name_bn' => 'জীববিজ্ঞান ২য় পত্র',
                'code' => '179',
                'paper_of' => 'Biology',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Agriculture Education',
                'name_bn' => 'কৃষিশিক্ষা',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Agriculture Education 1st Paper',
                'name_bn' => 'কৃষিশিক্ষা ১ম পত্র',
                'code' => '239',
                'paper_of' => 'Agriculture Education',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Agriculture Education 2nd Paper',
                'name_bn' => 'কৃষিশিক্ষা ২য় পত্র',
                'code' => '240',
                'paper_of' => 'Agriculture Education',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Islamic Studies',
                'name_bn' => 'ইসলাম শিক্ষা',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Islamic Studies 1st Paper',
                'name_bn' => 'ইসলাম শিক্ষা ১ম পত্র',
                'code' => '249',
                'paper_of' => 'Islamic Studies',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Islamic Studies 2nd Paper',
                'name_bn' => 'ইসলাম শিক্ষা ২য় পত্র',
                'code' => '250',
                'paper_of' => 'Islamic Studies',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Accounting',
                'name_bn' => 'হিসাববিজ্ঞান',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Accounting 1st Paper',
                'name_bn' => 'হিসাববিজ্ঞান ১ম পত্র',
                'code' => '253',
                'paper_of' => 'Accounting',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Accounting 2nd Paper',
                'name_bn' => 'হিসাববিজ্ঞান ২য় পত্র',
                'code' => '254',
                'paper_of' => 'Accounting',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Higher Mathematics',
                'name_bn' => 'উচ্চতর গণিত',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Higher Mathematics 1st Paper',
                'name_bn' => 'উচ্চতর গণিত ১ম পত্র',
                'code' => '265',
                'paper_of' => 'Higher Mathematics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Higher Mathematics 2nd Paper',
                'name_bn' => 'উচ্চতর গণিত ২য় পত্র',
                'code' => '266',
                'paper_of' => 'Higher Mathematics',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Islamic History and Culture',
                'name_bn' => 'ইসলামের ইতিহাস ও সংস্কৃতি',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Islamic History and Culture 1st Paper',
                'name_bn' => 'ইসলামের ইতিহাস ও সংস্কৃতি ১ম পত্র',
                'code' => '267',
                'paper_of' => 'Islamic History and Culture',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Islamic History and Culture 2nd Paper',
                'name_bn' => 'ইসলামের ইতিহাস ও সংস্কৃতি ২য় পত্র',
                'code' => '268',
                'paper_of' => 'Islamic History and Culture',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Civics and Good Governance',
                'name_bn' => 'পৌরনীতি ও সুশাসন',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Civics and Good Governance 1st Paper',
                'name_bn' => 'পৌরনীতি ও সুশাসন ১ম পত্র',
                'code' => '269',
                'paper_of' => 'Civics and Good Governance',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Civics and Good Governance 2nd Paper',
                'name_bn' => 'পৌরনীতি ও সুশাসন ২য় পত্র',
                'code' => '270',
                'paper_of' => 'Civics and Good Governance',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Social Work',
                'name_bn' => 'সমাজকর্ম',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Social Work 1st Paper',
                'name_bn' => 'সমাজকর্ম ১ম পত্র',
                'code' => '271',
                'paper_of' => 'Social Work',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Social Work 2nd Paper',
                'name_bn' => 'সমাজকর্ম ২য় পত্র',
                'code' => '272',
                'paper_of' => 'Social Work',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Information and Communication Technology',
                'name_bn' => 'তথ্য ও যোগাযোগ প্রযুক্তি',
                'code' => '275',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => true,
            ],
            [
                'name' => 'Business Organization and Management',
                'name_bn' => 'ব্যবসায় সংগঠন ও ব্যবস্থাপনা',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Business Organization and Management 1st Paper',
                'name_bn' => 'ব্যবসায় সংগঠন ও ব্যবস্থাপনা ১ম পত্র',
                'code' => '277',
                'paper_of' => 'Business Organization and Management',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Business Organization and Management 2nd Paper',
                'name_bn' => 'ব্যবসায় সংগঠন ও ব্যবস্থাপনা ২য় পত্র',
                'code' => '278',
                'paper_of' => 'Business Organization and Management',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Production Management and Marketing',
                'name_bn' => 'উৎপাদন ব্যবস্থাপনা ও বিপণন',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Production Management and Marketing 1st Paper',
                'name_bn' => 'উৎপাদন ব্যবস্থাপনা ও বিপণন ১ম পত্র',
                'code' => '286',
                'paper_of' => 'Production Management and Marketing',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'Production Management and Marketing 2nd Paper',
                'name_bn' => 'উৎপাদন ব্যবস্থাপনা ও বিপণন ২য় পত্র',
                'code' => '287',
                'paper_of' => 'Production Management and Marketing',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'History',
                'name_bn' => 'ইতিহাস',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'History 1st Paper',
                'name_bn' => 'ইতিহাস ১ম পত্র',
                'code' => '304',
                'paper_of' => 'History',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
            [
                'name' => 'History 2nd Paper',
                'name_bn' => 'ইতিহাস ২য় পত্র',
                'code' => '305',
                'paper_of' => 'History',
                'has_written' => true,
                'has_mcq' => true,
                'has_practical' => false,
            ],
        ];
    }
}
