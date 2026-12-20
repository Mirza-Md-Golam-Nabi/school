<?php

namespace App\Filament\Resources\Marksheets\Concerns;

use App\Actions\BuildCombinedClassMarksheetPdfAction;
use App\Actions\GenerateMarksheetsForExamAction;
use App\Enums\MarksheetBundleType;
use App\Enums\MarksheetOrientation;
use App\Filament\Resources\Concerns\PageOrientationFields;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\MarksheetBundle;
use App\Support\ExamPdfFileName;
use App\Support\MarksheetLayout;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Generate Marksheets and Download Marksheets (PDF) actions of one class,
 * shared by Document Management's class marksheet page (exam picked in the
 * modal) and an exam's Marksheets tab (exam fixed to the open exam).
 */
trait ManagesClassMarksheets
{
    /**
     * Download-modal pattern for failed students filtered by how many subjects
     * they failed - always built on the fly, never stored.
     */
    public const PATTERN_FAILED_BY_SUBJECT_COUNT = 'failed_by_subject_count';

    /**
     * The class whose marksheets are generated and downloaded.
     */
    abstract protected function marksheetClassId(): int;

    /**
     * The exam the actions are fixed to; null lets the user pick one.
     */
    protected function fixedMarksheetExam(): ?Exam
    {
        return null;
    }

    /**
     * The name shown after the modal headings.
     */
    protected function marksheetModalContext(): string
    {
        $className = Classes::query()->find($this->marksheetClassId())?->name ?? 'Class';
        $exam = $this->fixedMarksheetExam();

        return $exam ? "{$className} ({$exam->examType?->name} - {$exam->session_label})" : $className;
    }

    protected function generateMarksheetsAction(): Action
    {
        return Action::make('generateMarksheets')
            ->label('Generate Marksheets')
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->color('success')
            ->schema([
                $this->examField(),
                $this->documentLanguageSection(),
                PageOrientationFields::preview(),
                $this->orientationRadio(live: true),
            ])
            ->modalHeading(fn (): string => 'Generate Marksheets - '.$this->marksheetModalContext())
            ->modalDescription(fn (): string => ($this->fixedMarksheetExam()
                ? 'এই exam-এ ranking calculate হয়েছে এমন সব active student-এর marksheet তৈরি হবে।'
                : 'Marksheets will be generated for every active student in this class who already has a calculated ranking for the selected exam.')
                .' সাথে সব / পাশ / ফেল student-দের ৩টা combined PDF-ও তৈরি হবে, যাতে পরে সাথে সাথে download করা যায়।')
            ->modalSubmitActionLabel('Generate')
            ->action(function (array $data): void {
                $exam = $this->marksheetExam($data);

                $result = app(GenerateMarksheetsForExamAction::class)
                    ->handle($exam, auth()->id(), $data['subjectLanguage'] ?? 'en', $this->orientationValue($data['orientation'] ?? null));

                Notification::make()
                    ->title('Marksheet generation queued')
                    ->body(
                        "Created: {$result['created']} | Regenerated: {$result['regenerated']} | ".
                        "Skipped (no ranking yet): {$result['skipped_no_ranking']}"
                    )
                    ->success()
                    ->send();
            });
    }

    protected function downloadMarksheetsAction(): Action
    {
        return Action::make('downloadMarksheets')
            ->label('Download Marksheets (PDF)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('primary')
            ->schema([
                $this->examField(liveWithDefault: true),

                Radio::make('pattern')
                    ->label('কাদের Marksheet download করবেন?')
                    ->options(fn (Get $get): array => $this->downloadPatternOptions($get('exam_id'), $get('subjectLanguage'), $this->orientationValue($get('orientation'))))
                    ->descriptions(fn (Get $get): array => $this->downloadPatternDescriptions($get('exam_id'), $get('subjectLanguage'), $this->orientationValue($get('orientation'))))
                    ->default(MarksheetBundleType::All->value)
                    ->live()
                    ->required(),

                Grid::make(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('failed_from')
                            ->label('কত বিষয়ে ফেল (থেকে)')
                            ->integer()
                            ->minValue(1)
                            ->required(),

                        TextInput::make('failed_to')
                            ->label('কত বিষয় পর্যন্ত (ঐচ্ছিক)')
                            ->helperText('খালি রাখলে শুধু উপরের সংখ্যক বিষয়ে ফেল করা student আসবে।')
                            ->integer()
                            ->minValue(fn (Get $get): int => max(1, (int) $get('failed_from'))),
                    ])
                    ->visible(fn (Get $get): bool => $get('pattern') === self::PATTERN_FAILED_BY_SUBJECT_COUNT)
                    ->columnSpanFull(),

                $this->documentLanguageSection(live: true),

                PageOrientationFields::preview(),

                $this->orientationRadio(live: true, rememberLastGeneration: true),

                View::make('filament.shared.marksheet-download-loading'),
            ])
            ->modalHeading(fn (): string => 'Download Marksheets - '.$this->marksheetModalContext())
            ->modalDescription('সবুজ ✓ চিহ্ন মানে PDF আগে থেকেই তৈরি আছে - সাথে সাথে download হবে। বাকিগুলো এখনই তৈরি হয়ে download হবে, তাই একটু সময় লাগতে পারে।')
            ->modalSubmitActionLabel('Download')
            ->action(fn (array $data): ?StreamedResponse => $this->downloadMarksheets($data));
    }

    /**
     * The fixed exam, or the one picked in the modal.
     *
     * @param  array<string, mixed>  $data
     */
    private function marksheetExam(array $data): Exam
    {
        return $this->fixedMarksheetExam() ?? Exam::findOrFail((int) $data['exam_id']);
    }

    /**
     * Serve the stored bundle when it is ready in the chosen language; otherwise
     * (or for the failed-subject-count filter) build the PDF right now.
     *
     * @param  array{exam_id?: int|string, pattern: string, subjectLanguage?: string, orientation?: mixed, failed_from?: int|string|null, failed_to?: int|string|null}  $data
     */
    private function downloadMarksheets(array $data): ?StreamedResponse
    {
        $exam = $this->marksheetExam($data);
        $class = Classes::findOrFail($this->marksheetClassId());
        $subjectLanguage = $data['subjectLanguage'] ?? 'en';
        $orientation = $this->orientationValue($data['orientation'] ?? null) ?? MarksheetLayout::orientation($class)->value;
        $pattern = $data['pattern'];

        $bundleType = MarksheetBundleType::tryFrom($pattern);

        if ($bundleType) {
            $bundle = $this->bundlesFor($exam->id)->get($bundleType->value);

            if ($bundle?->isReadyFor($subjectLanguage, $orientation)) {
                if ($bundle->student_count === 0) {
                    $this->notifyNoMarksheets($pattern);

                    return null;
                }

                return Storage::disk('local')->download($bundle->file_path, $this->downloadFileName($class, $exam, $pattern));
            }
        }

        $minFailedSubjects = null;
        $maxFailedSubjects = null;

        if ($pattern === self::PATTERN_FAILED_BY_SUBJECT_COUNT) {
            $minFailedSubjects = (int) $data['failed_from'];
            $maxFailedSubjects = filled($data['failed_to'] ?? null) ? (int) $data['failed_to'] : $minFailedSubjects;
        }

        $resultFilter = $bundleType?->resultFilter();
        $buildCombinedClassMarksheetPdf = app(BuildCombinedClassMarksheetPdfAction::class);

        $hasMatchingMarksheets = $buildCombinedClassMarksheetPdf
            ->generatedMarksheetsQuery($class, $exam, $resultFilter, $minFailedSubjects, $maxFailedSubjects)
            ->exists();

        if (! $hasMatchingMarksheets) {
            $this->notifyNoMarksheets($pattern);

            return null;
        }

        $pdf = $buildCombinedClassMarksheetPdf->handle($class, $exam, $subjectLanguage, $resultFilter, $minFailedSubjects, $maxFailedSubjects, $orientation);

        return response()->streamDownload(
            function () use ($pdf): void {
                echo $pdf;
            },
            $this->downloadFileName($class, $exam, $pattern, $minFailedSubjects, $maxFailedSubjects),
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function notifyNoMarksheets(string $pattern): void
    {
        Notification::make()
            ->title('কোনো Marksheet পাওয়া যায়নি')
            ->body(match ($pattern) {
                MarksheetBundleType::Passed->value => 'এই exam-এ সব বিষয়ে পাশ করা কোনো student-এর generate করা marksheet নেই।',
                MarksheetBundleType::Failed->value => 'এই exam-এ ফেল করা কোনো student-এর generate করা marksheet নেই।',
                self::PATTERN_FAILED_BY_SUBJECT_COUNT => 'এই সংখ্যক বিষয়ে ফেল করা কোনো student-এর generate করা marksheet নেই।',
                default => 'এই ক্লাস ও exam-এর জন্য এখনো কোনো marksheet generate হয়নি। আগে "Generate Marksheets" চালান এবং generation শেষ হওয়া পর্যন্ত অপেক্ষা করুন, তারপর আবার ডাউনলোড করুন।',
            })
            ->danger()
            ->send();
    }

    private function downloadFileName(Classes $class, Exam $exam, string $pattern, ?int $minFailedSubjects = null, ?int $maxFailedSubjects = null): string
    {
        $suffix = match (true) {
            $pattern === self::PATTERN_FAILED_BY_SUBJECT_COUNT => $minFailedSubjects === $maxFailedSubjects
                ? "failed-{$minFailedSubjects}-subjects"
                : "failed-{$minFailedSubjects}-to-{$maxFailedSubjects}-subjects",
            $pattern === MarksheetBundleType::All->value => null,
            default => $pattern,
        };

        return ExamPdfFileName::forClass('marksheets', $class, $exam, $suffix);
    }

    /**
     * Pattern radio options; a stored, ready bundle gets a green check mark.
     *
     * @return array<string, string|HtmlString>
     */
    private function downloadPatternOptions(mixed $examId, mixed $subjectLanguage, ?string $orientation): array
    {
        $bundles = $this->bundlesFor($examId);
        $subjectLanguage = (string) ($subjectLanguage ?: 'en');

        $options = [];

        foreach (MarksheetBundleType::cases() as $type) {
            $label = $type->getLabel();

            $options[$type->value] = $bundles->get($type->value)?->isReadyFor($subjectLanguage, $orientation)
                ? new HtmlString(e($label).' <span title="তৈরি আছে" style="color: rgb(22 163 74); font-weight: 700;">&#10004;</span>')
                : $label;
        }

        $options[self::PATTERN_FAILED_BY_SUBJECT_COUNT] = 'নির্দিষ্ট সংখ্যক বিষয়ে ফেল করা student';

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function downloadPatternDescriptions(mixed $examId, mixed $subjectLanguage, ?string $orientation): array
    {
        $bundles = $this->bundlesFor($examId);
        $subjectLanguage = (string) ($subjectLanguage ?: 'en');

        $descriptions = [];

        foreach (MarksheetBundleType::cases() as $type) {
            $bundle = $bundles->get($type->value);

            $descriptions[$type->value] = match (true) {
                $bundle === null => 'এখনো তৈরি হয়নি - download-এর সময় তৈরি হবে।',
                $bundle->isGenerating() => 'তৈরি হচ্ছে… এখন download করলে নতুন করে তৈরি হবে।',
                ! $bundle->is_generated => 'তৈরি নেই - download-এর সময় তৈরি হবে।',
                $bundle->subject_language !== $subjectLanguage => ($bundle->subject_language === 'bn' ? 'বাংলা' : 'English').'-এ তৈরি আছে - এই ভাষায় download-এর সময় তৈরি হবে।',
                $orientation !== null && $bundle->orientation !== $orientation => (MarksheetOrientation::tryFrom((string) $bundle->orientation)?->getLabel() ?? $bundle->orientation).'-এ তৈরি আছে - এই দিকে download-এর সময় তৈরি হবে।',
                ! $bundle->isReadyFor($subjectLanguage) => 'ফাইল পাওয়া যায়নি - download-এর সময় তৈরি হবে।',
                default => "তৈরি আছে - {$bundle->student_count} জন student।",
            };
        }

        $descriptions[self::PATTERN_FAILED_BY_SUBJECT_COUNT] = 'যেমন: শুধু ১ বিষয়ে, অথবা ১ থেকে ৩ বিষয়ে ফেল - download-এর সময় তৈরি হবে।';

        return $descriptions;
    }

    /**
     * @return Collection<string, MarksheetBundle>
     */
    private function bundlesFor(mixed $examId): Collection
    {
        if (blank($examId)) {
            return collect();
        }

        return MarksheetBundle::where('exam_id', (int) $examId)
            ->get()
            ->keyBy(fn (MarksheetBundle $bundle): string => $bundle->type->value);
    }

    /**
     * @return Collection<int, string>
     */
    private function examOptions(): Collection
    {
        return Exam::query()
            ->with(['examType', 'class'])
            ->where('class_id', $this->marksheetClassId())
            ->orderByDesc('start_date')
            ->get()
            ->mapWithKeys(fn (Exam $exam) => [$exam->id => "{$exam->examType?->name} - {$exam->session_label}"]);
    }

    /**
     * The exam picker, or - when the exam is fixed - a hidden field holding it
     * so the pattern / orientation hints can still read it.
     */
    private function examField(bool $liveWithDefault = false): Field
    {
        $fixedExam = $this->fixedMarksheetExam();

        if ($fixedExam) {
            return Hidden::make('exam_id')->default($fixedExam->id);
        }

        $select = Select::make('exam_id')
            ->label('Exam')
            ->options(fn (): Collection => $this->examOptions())
            ->searchable()
            ->native(false)
            ->required();

        if ($liveWithDefault) {
            $select->default(fn (): ?int => $this->examOptions()->keys()->first())->live();
        }

        return $select;
    }

    /**
     * Portrait / landscape for the PDFs - pre-set to the class's marksheet
     * setting; for a download, to the way the exam's marksheets were last
     * generated.
     */
    private function orientationRadio(bool $live = false, bool $rememberLastGeneration = false): Radio
    {
        return Radio::make('orientation')
            ->label('Page Orientation')
            ->options(MarksheetOrientation::class)
            ->default(function (Get $get) use ($rememberLastGeneration): string {
                $lastGenerated = $rememberLastGeneration ? $this->bundlesFor($get('exam_id'))->get(MarksheetBundleType::All->value)?->orientation : null;

                return $lastGenerated ?? MarksheetLayout::orientation(Classes::query()->find($this->marksheetClassId()))->value;
            })
            ->helperText('ডিফল্টে ক্লাসের (না থাকলে Institute Settings-এর) মার্কশিট সেটিং অনুযায়ী। কলাম বেশি হলে Landscape ভালো।')
            ->inline()
            ->live(condition: $live)
            ->required();
    }

    private function orientationValue(mixed $orientation): ?string
    {
        return $orientation instanceof MarksheetOrientation ? $orientation->value : MarksheetOrientation::tryFrom((string) $orientation)?->value;
    }

    private function documentLanguageSection(bool $live = false): Section
    {
        return Section::make('Document Language')
            ->schema([
                Radio::make('subjectLanguage')
                    ->hiddenLabel()
                    ->options([
                        'en' => 'English',
                        'bn' => 'বাংলা',
                    ])
                    ->default(fn (): string => app()->getLocale())
                    ->inline()
                    ->inlineLabel(false)
                    ->live(condition: $live)
                    ->required(),
            ]);
    }
}
