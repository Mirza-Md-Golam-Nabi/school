<?php

namespace App\Filament\Resources\AdmitCards\Pages;

use App\Actions\BuildCombinedClassAdmitCardsPdfAction;
use App\Actions\GenerateAdmitCardsForExamAction;
use App\Filament\Resources\AdmitCards\AdmitCardResource;
use App\Filament\Resources\AdmitCards\Schemas\AdmitCardDesignRadio;
use App\Filament\Resources\AdmitCards\Schemas\AdmitCardLanguageRadios;
use App\Filament\Resources\AdmitCards\Tables\AdmitCardsTable;
use App\Models\AdmitCard;
use App\Models\AdmitCardBundle;
use App\Models\Classes;
use App\Models\Exam;
use App\Support\PdfGenerationProgress;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ManageClassAdmitCards extends ListRecords
{
    protected static string $resource = AdmitCardResource::class;

    #[Url(as: 'class')]
    public int $classId = 0;

    public function getTitle(): string|Htmlable
    {
        if ($this->classId) {
            return (Classes::query()->find($this->classId)?->name ?? 'Class').' - Admit Cards';
        }

        return 'Admit Cards';
    }

    public function table(Table $table): Table
    {
        $table = parent::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHas(
                'student', fn ($q) => $q->where('current_class_id', $this->classId)
            ))
            ->description(fn (): ?View => PdfGenerationProgress::for(
                AdmitCard::query()->whereHas('student', fn (Builder $query) => $query->where('current_class_id', $this->classId)),
                AdmitCardBundle::query()->whereHas('exam', fn (Builder $query) => $query->where('class_id', $this->classId)),
            )->toView('Admit Card'));

        $examFilter = $table->getFilter('exam_id');

        if ($examFilter instanceof SelectFilter) {
            $examFilter->options(fn (): array => AdmitCardsTable::examFilterOptions($this->classId));
        }

        return $table;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('All Classes')
                ->url(AdmitCardResource::getUrl('index'))
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray'),

            Action::make('generateAdmitCards')
                ->label('Generate Admit Cards')
                ->icon(Heroicon::OutlinedDocumentPlus)
                ->color('success')
                ->schema([
                    Select::make('exam_id')
                        ->label('Exam')
                        ->options(fn () => Exam::query()
                            ->with(['examType', 'class'])
                            ->where('class_id', $this->classId)
                            ->orderByDesc('start_date')
                            ->get()
                            ->mapWithKeys(fn (Exam $exam) => [$exam->id => "{$exam->examType?->name} - {$exam->session_label}"]))
                        ->searchable()
                        ->native(false)
                        ->required(),
                    Select::make('page_size')
                        ->label('Page Size')
                        ->options(['A4' => 'A4', 'A5' => 'A5'])
                        ->default('A4')
                        ->native(false)
                        ->required(),
                    AdmitCardLanguageRadios::make(),
                    ...AdmitCardDesignRadio::components(),
                    Checkbox::make('force')
                        ->label('Force - সব কার্ড নতুন করে তৈরি করুন')
                        ->helperText('চেক করলে যাদের কার্ড আগে থেকেই আছে (ডিজাইন, ভাষা ও Page Size একই হলেও) তাদের কার্ডও নতুন করে তৈরি হবে। প্রত্যেক শিক্ষার্থীর একটাই কার্ড থাকবে।')
                        ->default(false),
                ])
                ->modalWidth(Width::FiveExtraLarge)
                ->modalHeading(fn (): string => 'Generate Admit Cards - '.(Classes::query()->find($this->classId)?->name ?? 'Class'))
                ->modalSubmitActionLabel('Generate')
                ->action(function (array $data) {
                    $exam = Exam::findOrFail($data['exam_id']);

                    $result = app(GenerateAdmitCardsForExamAction::class)
                        ->handle(
                            $exam,
                            auth()->id(),
                            $data['page_size'],
                            $data['design'],
                            $data['routine_language'] ?? 'en',
                            $data['student_info_language'] ?? 'en',
                            (bool) ($data['force'] ?? false),
                        );

                    if ($result['without_routine']) {
                        Notification::make()
                            ->title('এই পরীক্ষার রুটিন এখনো দেওয়া হয়নি')
                            ->body('রুটিনসহ Admit Card বানাতে আগে Exam → Exam Schedule-এ বিষয় ও তারিখ দিন।')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Admit card generation queued')
                        ->body("Created: {$result['created']} | Regenerated: {$result['updated']} | Skipped (already exists): {$result['skipped']}")
                        ->success()
                        ->send();
                }),

            Action::make('downloadAllAdmitCards')
                ->label('Download All (PDF)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->schema([
                    Select::make('exam_id')
                        ->label('Exam')
                        ->options(fn () => Exam::query()
                            ->with(['examType', 'class'])
                            ->where('class_id', $this->classId)
                            ->orderByDesc('start_date')
                            ->get()
                            ->mapWithKeys(fn (Exam $exam) => [$exam->id => "{$exam->examType?->name} - {$exam->session_label}"]))
                        ->searchable()
                        ->native(false)
                        ->live()
                        ->helperText(fn (Get $get): ?string => $this->bundleStatus($get('exam_id')))
                        ->required(),
                ])
                ->modalHeading(fn (): string => 'Download All Admit Cards - '.(Classes::query()->find($this->classId)?->name ?? 'Class'))
                ->modalDescription('আগে থেকে generate করা সব admit card একটা A4 PDF-এ, প্রতি পেজে দুই কলামে অনেকগুলো, combine করে download হবে। PDF আগে থেকে তৈরি থাকলে সাথে সাথে download হবে, না থাকলে এখনই তৈরি হবে - একটু সময় লাগতে পারে।')
                ->modalSubmitActionLabel('Download')
                ->action(function (array $data) {
                    $examId = (int) $data['exam_id'];

                    $hasGeneratedAdmitCards = AdmitCard::where('exam_id', $examId)
                        ->where('is_generated', true)
                        ->whereHas('student', fn ($q) => $q->where('current_class_id', $this->classId))
                        ->exists();

                    if (! $hasGeneratedAdmitCards) {
                        Notification::make()
                            ->title('কোনো Admit Card পাওয়া যায়নি')
                            ->body('এই ক্লাস ও exam-এর জন্য এখনো কোনো admit card generate হয়নি। আগে "Generate Admit Cards" চালান এবং generation শেষ হওয়া পর্যন্ত অপেক্ষা করুন, তারপর আবার ডাউনলোড করুন।')
                            ->danger()
                            ->send();

                        return;
                    }

                    $this->redirect(route('admit-cards.class.download', [
                        'class' => $this->classId,
                        'exam' => $examId,
                    ]));
                }),
        ];
    }

    /**
     * Whether the chosen exam's combined PDF is already stored, still being
     * built, or will be built at download time.
     */
    private function bundleStatus(mixed $examId): ?string
    {
        $exam = blank($examId) ? null : Exam::find((int) $examId);

        if (! $exam) {
            return null;
        }

        $bundle = AdmitCardBundle::where('exam_id', $exam->id)->first();
        $currentCardCount = app(BuildCombinedClassAdmitCardsPdfAction::class)->admitCardsQuery($this->classId, $exam)->count();

        return match (true) {
            $bundle === null => 'এখনো তৈরি হয়নি - download-এর সময় তৈরি হবে।',
            $bundle->isGenerating() => 'তৈরি হচ্ছে… এখন download করলে নতুন করে তৈরি হবে।',
            ! $bundle->is_generated => 'তৈরি নেই - download-এর সময় তৈরি হবে।',
            $bundle->isReadyFor($currentCardCount) => "✓ তৈরি আছে - {$bundle->card_count}টি admit card, সাথে সাথে download হবে।",
            default => 'আগের ফাইলটা পুরনো হয়ে গেছে - download-এর সময় নতুন করে তৈরি হবে।',
        };
    }
}
