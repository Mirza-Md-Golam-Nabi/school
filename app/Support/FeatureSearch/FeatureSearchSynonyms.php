<?php

namespace App\Support\FeatureSearch;

/**
 * Words that mean the same thing in the admin feature search, mostly the
 * English and the Bangla name of one thing, so "exam mark" also finds the
 * user-guide section "মার্কস এন্ট্রি". Words are written as the search
 * normalizes them: lower case, an English plural without its "s".
 */
class FeatureSearchSynonyms
{
    /**
     * @return list<list<string>>
     */
    public static function groups(): array
    {
        return [
            ['exam', 'পরীক্ষা', 'এক্সাম', 'পরিক্ষা'],
            ['mark', 'মার্ক', 'মার্কস', 'নম্বর', 'নাম্বার', 'number'],
            ['result', 'রেজাল্ট', 'ফলাফল'],
            ['marksheet', 'মার্কশিট', 'মার্কসশিট', 'transcript'],
            ['attendance', 'উপস্থিতি', 'হাজিরা', 'hajira', 'present'],
            ['absent', 'অনুপস্থিত', 'অনুপস্থিতি'],
            ['fee', 'ফি', 'ফিস'],
            ['salary', 'বেতন', 'beton'],
            ['student', 'শিক্ষার্থী', 'ছাত্র', 'ছাত্রী'],
            ['teacher', 'শিক্ষক', 'শিক্ষিকা'],
            ['staff', 'স্টাফ', 'কর্মচারী'],
            ['class', 'ক্লাস', 'শ্রেণি', 'শ্রেণী'],
            ['section', 'সেকশন', 'শাখা'],
            ['subject', 'বিষয়', 'সাবজেক্ট'],
            ['notice', 'নোটিশ', 'বিজ্ঞপ্তি'],
            ['leave', 'ছুটি'],
            ['card', 'কার্ড'],
            ['admit', 'প্রবেশপত্র', 'এডমিট', 'অ্যাডমিট'],
            ['promote', 'promotion', 'প্রমোশন', 'উত্তীর্ণ'],
            ['invoice', 'ইনভয়েস', 'বিল'],
            ['discount', 'ছাড়', 'মওকুফ', 'waiver'],
            ['payment', 'জমা', 'পরিশোধ', 'আদায়'],
            ['report', 'রিপোর্ট', 'প্রতিবেদন'],
            ['setting', 'সেটিংস', 'সেটিং'],
            ['password', 'পাসওয়ার্ড'],
            ['publish', 'প্রকাশ'],
            ['rank', 'মেধাক্রম', 'merit', 'র‍্যাংক'],
            ['routine', 'schedule', 'রুটিন', 'সময়সূচি'],
            ['group', 'গ্রুপ', 'বিভাগ'],
            ['signature', 'স্বাক্ষর', 'সিগনেচার'],
            ['logo', 'লোগো'],
            ['sms', 'এসএমএস', 'মেসেজ', 'message'],
            ['account', 'হিসাব', 'অ্যাকাউন্ট'],
            ['income', 'আয়'],
            ['expense', 'ব্যয়', 'খরচ'],
            ['create', 'add', 'new', 'তৈরি', 'যোগ', 'নতুন'],
            ['download', 'ডাউনলোড'],
            ['print', 'প্রিন্ট', 'ছাপা'],
            ['excel', 'এক্সেল', 'xlsx'],
            ['pdf', 'পিডিএফ'],
            ['edit', 'সম্পাদনা', 'পরিবর্তন', 'বদলানো', 'change'],
            ['delete', 'মুছে', 'মোছা', 'remove'],
            ['entry', 'input', 'ইনপুট', 'এন্ট্রি', 'দেওয়া', 'দিব', 'দিবো', 'দেব', 'দেবো', 'দিতে', 'দিই', 'dibo', 'debo'],
            ['take', 'নেওয়া', 'নিব', 'নিবো', 'নেব', 'নেবো', 'নিতে', 'nibo', 'nebo'],
            ['roll', 'রোল'],
            ['tabulation', 'ট্যাবুলেশন'],
            ['grade', 'গ্রেড', 'gpa', 'জিপিএ'],
            ['merge', 'মার্জ'],
            ['tc', 'টিসি', 'ছাড়পত্র'],
            ['photo', 'ছবি'],
            ['login', 'লগইন'],
        ];
    }

    /**
     * Question words dropped from what was typed ("মার্কস কিভাবে দিব" searches
     * "মার্কস দিব"), unless nothing else is left.
     *
     * @return list<string>
     */
    public static function stopWords(): array
    {
        return [
            'কিভাবে', 'কীভাবে', 'কিভাবেই', 'কোথায়', 'কোথা', 'কোনটা', 'কোন', 'কি', 'কী', 'কেন', 'কিসে',
            'আমি', 'আমার', 'আমাদের', 'করব', 'করবো', 'করতে', 'করে', 'করা', 'যায়', 'যাবে', 'হবে', 'হয়', 'চাই',
            'এর', 'ও', 'এবং', 'জন্য', 'টা', 'টি', 'গুলো',
            'how', 'to', 'do', 'i', 'where', 'is', 'the', 'a', 'an', 'can', 'what', 'in', 'of', 'for', 'my', 'me',
            'kivabe', 'kibhabe', 'kothay', 'ki', 'korbo', 'kori', 'korte', 'amar', 'ami', 'jabe',
        ];
    }

    /**
     * Every word that means the same as one typed word, the word itself first.
     * A Bangla word with an ending ("পরীক্ষার") counts as the word it starts with.
     *
     * @return list<string>
     */
    public static function expand(string $word): array
    {
        static $index = null;

        if ($index === null) {
            $index = [];

            foreach (self::groups() as $group) {
                foreach ($group as $member) {
                    $index[$member] = $group;
                }
            }
        }

        if (isset($index[$word])) {
            return array_values(array_unique([$word, ...$index[$word]]));
        }

        if (preg_match('/[^\x00-\x7F]/', $word)) {
            foreach ($index as $member => $group) {
                if (mb_strlen($member) >= 3 && str_starts_with($word, $member) && mb_strlen($word) - mb_strlen($member) <= 2) {
                    return array_values(array_unique([$word, ...$group]));
                }
            }
        }

        return [$word];
    }
}
