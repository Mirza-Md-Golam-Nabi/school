<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What a studentship certificate is needed for, printed in either language.
 */
enum CertificatePurpose: string implements HasLabel
{
    case Scholarship = 'scholarship';
    case BankAccount = 'bank_account';
    case Passport = 'passport';
    case BirthRegistration = 'birth_registration';
    case Admission = 'admission';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scholarship => 'বৃত্তি / উপবৃত্তি',
            self::BankAccount => 'ব্যাংক অ্যাকাউন্ট খোলা',
            self::Passport => 'পাসপোর্ট',
            self::BirthRegistration => 'জন্ম নিবন্ধন',
            self::Admission => 'ভর্তি',
            self::Other => 'অন্যান্য',
        };
    }

    public function getEnglishLabel(): string
    {
        return match ($this) {
            self::Scholarship => 'scholarship / stipend',
            self::BankAccount => 'opening a bank account',
            self::Passport => 'passport application',
            self::BirthRegistration => 'birth registration',
            self::Admission => 'admission',
            self::Other => 'other',
        };
    }

    public function labelFor(string $language): string
    {
        return $language === 'en' ? $this->getEnglishLabel() : $this->getLabel();
    }
}
