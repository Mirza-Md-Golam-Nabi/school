<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TransferCertificateReason: string implements HasLabel
{
    case GuardianTransfer = 'guardian_transfer';
    case AdmissionElsewhere = 'admission_elsewhere';
    case AddressChange = 'address_change';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::GuardianTransfer => 'অভিভাবকের কর্মস্থল বদলি',
            self::AdmissionElsewhere => 'অন্য প্রতিষ্ঠানে ভর্তি',
            self::AddressChange => 'ঠিকানা পরিবর্তন',
            self::Other => 'অন্যান্য',
        };
    }
}
