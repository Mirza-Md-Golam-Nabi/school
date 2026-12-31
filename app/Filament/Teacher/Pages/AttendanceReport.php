<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Concerns\DownloadsClassAttendanceReports;
use App\Filament\Teacher\Concerns\ForClassTeachersOnly;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * A class teacher's monthly student attendance PDF - only for the classes they
 * are class teacher of. The download route checks the same thing again.
 */
class AttendanceReport extends Page
{
    use DownloadsClassAttendanceReports;
    use ForClassTeachersOnly;

    protected string $view = 'filament.shared.attendance-report-downloads';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Attendance';

    protected static ?string $navigationLabel = 'Attendance Report';

    protected static ?string $title = 'Attendance Report';

    protected static ?int $navigationSort = 5;

    public function mount(): void
    {
        $this->fillClassReportForm();
    }

    protected static function reportClassIds(): ?array
    {
        return static::ownClassIds();
    }
}
