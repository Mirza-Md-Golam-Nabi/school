<?php

namespace App\Filament\Resources\AttendanceDevices\Actions;

use App\Actions\Attendance\BuildCardListPdfAction;
use App\Actions\Attendance\BuildCardNumberSpreadsheetAction;
use App\Actions\Attendance\BuildCardRosterAction;
use App\Actions\Attendance\ImportCardNumbersAction;
use App\Enums\CardListFilter;
use App\Enums\CardListOrder;
use App\Models\AttendanceDevice;
use App\Support\BengaliNumber;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The card number buttons: an Excel file to fill numbers in, its upload, and a PDF
 * to check cards against. On the Attendance Devices list they cover the whole
 * school; given a device, only the people linked to it.
 */
class CardNumberActions
{
    private const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const SHOWN_ERRORS = 15;

    /**
     * One "Card Excel" button that opens a menu with the download and the upload.
     */
    public static function excel(?AttendanceDevice $device = null): ActionGroup
    {
        return ActionGroup::make([self::downloadExcel($device), self::uploadExcel($device)])
            ->label('Card Excel')
            ->icon(Heroicon::OutlinedTableCells)
            ->color('info')
            ->button();
    }

    private static function downloadExcel(?AttendanceDevice $device): Action
    {
        return self::downloadAction(
            'downloadCardExcel',
            'Download Card Excel',
            [CardListFilter::WithoutCard, CardListFilter::Everyone],
            CardListFilter::WithoutCard,
            app(BuildCardNumberSpreadsheetAction::class)->handle(...),
            'xlsx',
            self::XLSX_TYPE,
            $device,
        )->modalDescription(self::deviceNote($device).'ফাইলের "Card Number" ঘরে কার্ডের গায়ের নম্বর লিখে "Upload Card Excel" দিয়ে আপলোড করুন। প্রতি ক্লাস, শিক্ষক ও স্টাফ আলাদা শিটে থাকবে।');
    }

    public static function downloadPdf(?AttendanceDevice $device = null): Action
    {
        return self::downloadAction(
            'downloadCardPdf',
            'Download Card PDF',
            CardListFilter::cases(),
            CardListFilter::Everyone,
            app(BuildCardListPdfAction::class)->handle(...),
            'pdf',
            'application/pdf',
            $device,
        )->modalDescription(self::deviceNote($device).'নাম, রোল, Enroll ID ও কার্ড নম্বরের তালিকা - হাতে নিয়ে কার্ড মিলিয়ে দেখার জন্য। প্রতি ক্লাস নতুন পৃষ্ঠায় শুরু হবে।');
    }

    private static function uploadExcel(?AttendanceDevice $device): Action
    {
        return Action::make('uploadCardExcel')
            ->label('Upload Card Excel')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('warning')
            ->modalDescription(self::deviceNote($device).'"Download Card Excel" থেকে নেওয়া ফাইলটা আপলোড করুন - সব শিট একসাথে পড়া হবে। খালি ঘর থাকলে আগের নম্বর থেকে যাবে। কোনো রো-তে ভুল থাকলে কিছুই সেভ হবে না, ভুলগুলো দেখানো হবে।')
            ->modalSubmitActionLabel('Upload')
            ->schema([
                FileUpload::make('file')
                    ->label('Excel File (.xlsx)')
                    ->acceptedFileTypes([self::XLSX_TYPE])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data) use ($device): void {
                $file = $data['file'];
                $result = app(ImportCardNumbersAction::class)->handle($file instanceof TemporaryUploadedFile ? $file->getRealPath() : (string) $file, $device);

                $result['errors'] === []
                    ? self::notifySaved($result['saved'])
                    : self::notifyErrors($result['errors']);
            });
    }

    /**
     * @param  array<int, CardListFilter>  $filters  The lists this file can be downloaded for.
     * @param  Closure(array<int, string>, CardListFilter, CardListOrder, ?AttendanceDevice): ?string  $contentsUsing
     */
    private static function downloadAction(string $name, string $label, array $filters, CardListFilter $defaultFilter, Closure $contentsUsing, string $extension, string $mimeType, ?AttendanceDevice $device): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('info')
            ->modalSubmitActionLabel('Download')
            ->schema([
                Select::make('audiences')
                    ->label('Whose data')
                    ->options(fn (): array => BuildCardRosterAction::audienceOptions())
                    ->default([BuildCardRosterAction::EVERYONE])
                    ->multiple()
                    ->required()
                    ->live()
                    ->helperText('একসাথে একাধিক ক্লাস, শিক্ষক ও স্টাফ বেছে নেওয়া যায়।'),
                Radio::make('list')
                    ->label('Which list')
                    ->options(collect($filters)->mapWithKeys(fn (CardListFilter $filter): array => [$filter->value => $filter->getLabel()])->all())
                    ->default($defaultFilter->value)
                    ->required()
                    ->live(),
                Radio::make('order')
                    ->label('Arrange students')
                    ->options(CardListOrder::class)
                    ->default(CardListOrder::SectionWise)
                    ->required()
                    ->visible(fn (Get $get): bool => BuildCardRosterAction::includesStudents($get('audiences') ?? [])),
                Text::make(fn (Get $get): string => self::countText($get('audiences') ?? [], CardListFilter::tryFrom((string) $get('list')) ?? $defaultFilter, $device)),
            ])
            ->action(function (array $data) use ($contentsUsing, $extension, $mimeType, $device): ?StreamedResponse {
                $filter = CardListFilter::from($data['list']);
                $contents = $contentsUsing($data['audiences'], $filter, $data['order'] ?? CardListOrder::SectionWise, $device);

                if ($contents === null) {
                    Notification::make()->warning()->title(self::emptyText($data['audiences'], $filter, $device))->send();

                    return null;
                }

                return response()->streamDownload(
                    fn () => print ($contents),
                    'card-numbers-'.($device ? (Str::slug($device->name) ?: "device-{$device->id}").'-' : '').now()->format('Y-m-d').".{$extension}",
                    ['Content-Type' => $mimeType],
                );
            });
    }

    /**
     * @param  array<int, string>  $audiences
     */
    private static function countText(array $audiences, CardListFilter $filter, ?AttendanceDevice $device): string
    {
        if ($audiences === []) {
            return 'কাদের তথ্য লাগবে বেছে নিন।';
        }

        $count = app(BuildCardRosterAction::class)->count($audiences, $filter, $device);

        return $count === 0 ? self::emptyText($audiences, $filter, $device) : BengaliNumber::convert((string) $count).' জনের তথ্য নামবে।';
    }

    /**
     * Why nobody matched: everyone (or no one) has a number, or there is no one at all.
     *
     * @param  array<int, string>  $audiences
     */
    private static function emptyText(array $audiences, CardListFilter $filter, ?AttendanceDevice $device): string
    {
        if ($filter === CardListFilter::Everyone || app(BuildCardRosterAction::class)->count($audiences, CardListFilter::Everyone, $device) === 0) {
            return 'এই তালিকায় কেউ নেই।';
        }

        return $filter === CardListFilter::WithCard ? 'কারও কার্ড নম্বর দেওয়া নেই।' : 'সবার কার্ড নম্বর দেওয়া আছে।';
    }

    private static function deviceNote(?AttendanceDevice $device): string
    {
        return $device ? 'শুধু এই ডিভাইসে যুক্ত মানুষদের জন্য। ' : '';
    }

    private static function notifySaved(int $saved): void
    {
        Notification::make()
            ->success()
            ->title($saved === 0 ? 'নতুন কোনো কার্ড নম্বর পাওয়া যায়নি' : BengaliNumber::convert((string) $saved).' জনের কার্ড নম্বর সেভ হয়েছে')
            ->body($saved === 0 ? null : 'পরের সিঙ্কে নম্বরগুলো ডিভাইসে যাবে।')
            ->send();
    }

    /**
     * @param  array<int, string>  $errors
     */
    private static function notifyErrors(array $errors): void
    {
        $remaining = count($errors) - self::SHOWN_ERRORS;

        Notification::make()
            ->danger()
            ->title('কিছুই সেভ হয়নি - ফাইলে '.BengaliNumber::convert((string) count($errors)).'টা ভুল আছে')
            ->body(implode('<br>', array_map('e', array_slice($errors, 0, self::SHOWN_ERRORS))).($remaining > 0 ? '<br>...আরও '.BengaliNumber::convert((string) $remaining).'টা' : ''))
            ->persistent()
            ->send();
    }
}
