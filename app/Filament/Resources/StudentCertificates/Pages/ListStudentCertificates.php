<?php

namespace App\Filament\Resources\StudentCertificates\Pages;

use App\Filament\Resources\StudentCertificates\StudentCertificateResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListStudentCertificates extends ListRecords
{
    protected static string $resource = StudentCertificateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('classTestimonials')
                ->label('Class Testimonials')
                ->icon('heroicon-o-users')
                ->url(ClassTestimonials::getUrl())
                ->visible(fn (): bool => ClassTestimonials::canAccess()),
        ];
    }
}
