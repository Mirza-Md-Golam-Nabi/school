<?php

namespace App\Filament\Resources\StudentCertificates\Pages;

use App\Filament\Resources\StudentCertificates\StudentCertificateResource;
use Filament\Resources\Pages\ListRecords;

class ListStudentCertificates extends ListRecords
{
    protected static string $resource = StudentCertificateResource::class;
}
