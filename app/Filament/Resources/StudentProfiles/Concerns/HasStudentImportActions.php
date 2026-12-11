<?php

namespace App\Filament\Resources\StudentProfiles\Concerns;

use App\Actions\BuildStudentImportTemplateAction;
use App\Actions\ExportStudentsForUpdateAction;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Actions\UpdateStudentsFromSpreadsheetAction;
use App\Models\Classes;
use App\Models\Section;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HasStudentImportActions
{
    /**
     * Excel দিয়ে একসাথে অনেক student যোগ করার দুটো ধাপ - ডেমো ফাইল ডাউনলোড, তারপর পূরণ
     * করা ফাইল আপলোড। $classId দিলে ফাইলে class কলাম খালি থাকা রো-গুলো সেই ক্লাসে যায়।
     */
    protected function studentImportActionGroup(?int $classId = null): ActionGroup
    {
        return ActionGroup::make([
            $this->downloadStudentImportTemplateAction($classId),
            $this->importStudentsAction($classId),
        ])
            ->label('Import (Excel)')
            ->icon(Heroicon::OutlinedTableCells)
            ->color('success')
            ->button();
    }

    protected function downloadStudentImportTemplateAction(?int $classId = null): Action
    {
        return Action::make('downloadStudentImportTemplate')
            ->label('Download Demo File')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(function () use ($classId): StreamedResponse {
                $contents = app(BuildStudentImportTemplateAction::class)->handle($classId ? Classes::find($classId) : null);

                return response()->streamDownload(
                    fn () => print ($contents),
                    'student-import-demo.xlsx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    protected function importStudentsAction(?int $classId = null): Action
    {
        return Action::make('importStudents')
            ->label('Upload Excel File')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('Import Students from Excel')
            ->modalDescription('ডেমো ফাইল ডাউনলোড করে পূরণ করুন, তারপর এখানে আপলোড করুন। ফাইলের কোনো রো-তে ভুল থাকলে কিছুই import হবে না - ভুলগুলো দেখানো হবে।')
            ->modalSubmitActionLabel('Import')
            ->schema([
                FileUpload::make('file')
                    ->label('Excel File (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $file = $data['file'];

                $result = app(ImportStudentsFromSpreadsheetAction::class)->handle(
                    $file instanceof TemporaryUploadedFile ? $file->getRealPath() : (string) $file,
                    $this->studentImportClassId(),
                );

                if ($result['errors'] !== []) {
                    $shown = array_slice($result['errors'], 0, 15);
                    $remaining = count($result['errors']) - count($shown);

                    Notification::make()
                        ->danger()
                        ->title('Import হয়নি - ফাইলে '.count($result['errors']).'টা ভুল আছে')
                        ->body(implode('<br>', array_map('e', $shown)).($remaining > 0 ? "<br>...আরও {$remaining}টা" : ''))
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$result['imported']} জন student import হয়েছে")
                    ->body('প্রত্যেকের login Student ID তার প্রোফাইলে আছে; password: "password" - প্রথম লগইনে বদলাতে হবে।')
                    ->persistent()
                    ->send();

                $this->sendSpreadsheetWarnings($result['warnings'] ?? [], 'Import হয়ে গেছে - চাইলে Student Profile থেকে ঠিক করে নিতে পারেন।');
            });
    }

    /**
     * বিদ্যমান student-দের তথ্য Excel দিয়ে আপডেট করার দুটো ধাপ - বর্তমান তথ্যসহ ফাইল
     * ডাউনলোড, তারপর পূরণ/সংশোধন করা ফাইল আপলোড।
     */
    protected function studentUpdateActionGroup(?int $classId = null): ActionGroup
    {
        return ActionGroup::make([
            $this->exportStudentsForUpdateAction($classId),
            $this->updateStudentsAction(),
        ])
            ->label('Update (Excel)')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('warning')
            ->button();
    }

    protected function exportStudentsForUpdateAction(?int $classId = null): Action
    {
        return Action::make('exportStudentsForUpdate')
            ->label('Download Students File')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalHeading('Download Students for Update')
            ->modalDescription('চলতি সেশনের active student-দের বর্তমান তথ্যসহ Excel ফাইল। খালি ঘর পূরণ বা ভুল ঠিক করে "Upload Updated File" দিয়ে আপলোড করুন।')
            ->modalSubmitActionLabel('Download')
            ->schema([
                Select::make('class_id')
                    ->label('Class')
                    ->options(fn (): array => $this->studentClassOptions())
                    ->default($classId)
                    ->hidden((bool) $classId)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('section_id', null)),
                Select::make('section_id')
                    ->label('Section')
                    ->placeholder('All sections')
                    ->options(fn (Get $get): array => filled($get('class_id')) ? Section::dropdownOptionsByClass((int) $get('class_id'))->all() : [])
                    ->visible(fn (Get $get): bool => filled($get('class_id')) && Section::dropdownOptionsByClass((int) $get('class_id'))->isNotEmpty()),
            ])
            ->action(function (array $data) use ($classId): StreamedResponse {
                $class = Classes::findOrFail($classId ?: $data['class_id']);
                abort_unless(array_key_exists($class->id, $this->studentClassOptions()), 403);

                $contents = app(ExportStudentsForUpdateAction::class)->handle($class, filled($data['section_id'] ?? null) ? (int) $data['section_id'] : null);

                return response()->streamDownload(
                    fn () => print ($contents),
                    'students-update-'.Str::slug($class->name).'.xlsx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    protected function updateStudentsAction(): Action
    {
        return Action::make('updateStudents')
            ->label('Upload Updated File')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('Update Students from Excel')
            ->modalDescription('"Download Students File" থেকে নেওয়া ফাইলটা আপলোড করুন। খালি ঘরের তথ্য মুছে যাবে। কোনো রো-র student খুঁজে না পেলে বা ভুল থাকলে কিছুই আপডেট হবে না - ভুলগুলো দেখানো হবে।')
            ->modalSubmitActionLabel('Update')
            ->visible(fn (): bool => $this->studentUpdatableClassIds() !== [])
            ->schema([
                FileUpload::make('file')
                    ->label('Excel File (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $file = $data['file'];

                $result = app(UpdateStudentsFromSpreadsheetAction::class)->handle(
                    $file instanceof TemporaryUploadedFile ? $file->getRealPath() : (string) $file,
                    $this->studentImportClassId(),
                    $this->studentUpdatableClassIds(),
                );

                if ($result['errors'] !== []) {
                    $shown = array_slice($result['errors'], 0, 15);
                    $remaining = count($result['errors']) - count($shown);

                    Notification::make()
                        ->danger()
                        ->title('Update হয়নি - ফাইলে '.count($result['errors']).'টা ভুল আছে')
                        ->body(implode('<br>', array_map('e', $shown)).($remaining > 0 ? "<br>...আরও {$remaining}টা" : ''))
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$result['updated']} জন student-এর তথ্য আপডেট হয়েছে")
                    ->send();

                $this->sendSpreadsheetWarnings($result['warnings'] ?? [], 'আপডেট হয়ে গেছে - চাইলে Student Profile থেকে ঠিক করে নিতে পারেন।');
            });
    }

    /**
     * Import/update আটকায় না এমন সতর্কবার্তা (একই রোল, main optional subject-এর
     * সংখ্যা না মেলা) - প্রথম ১৫টা দেখানো হয়।
     *
     * @param  array<int, string>  $warnings
     */
    private function sendSpreadsheetWarnings(array $warnings, string $footer): void
    {
        if ($warnings === []) {
            return;
        }

        $shown = array_slice($warnings, 0, 15);
        $remaining = count($warnings) - count($shown);

        Notification::make()
            ->warning()
            ->title('সতর্কতা - '.count($warnings).'টা বিষয় দেখে নিন')
            ->body(implode('<br>', array_map('e', $shown)).($remaining > 0 ? "<br>...আরও {$remaining}টা" : '')."<br><br>{$footer}")
            ->persistent()
            ->send();
    }

    /**
     * Students File ডাউনলোডের ক্লাস তালিকা (id => নাম) - অ্যাডমিন সব ক্লাস পান; ক্লাস টিচারের
     * পেজ শুধু নিজের ক্লাসগুলো দিয়ে এটা override করে।
     *
     * @return array<int, string>
     */
    protected function studentClassOptions(): array
    {
        return Classes::query()->orderBy('order')->pluck('name', 'id')->all();
    }

    /**
     * যে ক্লাসগুলোর student Excel আপলোড করে আপডেট করা যায়। null মানে সব ক্লাস (অ্যাডমিন);
     * খালি তালিকা মানে আপলোড বাটনই দেখাবে না।
     *
     * @return list<int>|null
     */
    protected function studentUpdatableClassIds(): ?array
    {
        return null;
    }

    /**
     * যে পেজে ক্লাস নির্দিষ্ট (StudentsByClass) সেখানে সেই ক্লাসের id; All Classes পেজে null।
     */
    protected function studentImportClassId(): ?int
    {
        return ($this->classId ?? 0) ?: null;
    }
}
