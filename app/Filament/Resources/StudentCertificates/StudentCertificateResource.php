<?php

namespace App\Filament\Resources\StudentCertificates;

use App\Enums\Permissions\DocumentPermission;
use App\Filament\Resources\StudentCertificates\Pages\ClassTestimonials;
use App\Filament\Resources\StudentCertificates\Pages\ListStudentCertificates;
use App\Filament\Resources\StudentCertificates\Tables\StudentCertificatesTable;
use App\Models\StudentCertificate;
use App\Traits\Permissions\HasEntityPermissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Every certificate issued, for reprinting and cancelling. One is issued from
 * the student's profile page, or a whole class's testimonials at once, and
 * never deleted - a mistake is cancelled so the verification page can say so.
 */
class StudentCertificateResource extends Resource
{
    use HasEntityPermissions;

    protected static ?string $model = StudentCertificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Document Management';

    protected static ?string $navigationLabel = 'Certificates';

    protected static ?string $modelLabel = 'certificate';

    protected static ?string $slug = 'certificates';

    public static function table(Table $table): Table
    {
        return StudentCertificatesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canCancel(StudentCertificate $certificate): bool
    {
        return $certificate->isIssued()
            && (bool) auth()->user()?->can(DocumentPermission::CANCEL_STUDENT_CERTIFICATES->value);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudentCertificates::route('/'),
            'class-testimonials' => ClassTestimonials::route('/class-testimonials'),
        ];
    }
}
