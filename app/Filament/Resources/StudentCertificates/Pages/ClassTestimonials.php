<?php

namespace App\Filament\Resources\StudentCertificates\Pages;

use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
use App\Actions\StudentCertificates\IssueClassTestimonialsAction;
use App\Actions\StudentCertificates\ResolveTestimonialClassesAction;
use App\Enums\Permissions\DocumentPermission;
use App\Enums\StudentConduct;
use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;
use App\Filament\Resources\StudentCertificates\Schemas\TestimonialForm;
use App\Filament\Resources\StudentCertificates\StudentCertificateResource;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Support\CertificateSettings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The testimonials of one class and session: who passed, who has one, issue
 * them to everyone at once, and download them all in one PDF.
 */
class ClassTestimonials extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = StudentCertificateResource::class;

    protected static ?string $title = 'Class Testimonials';

    protected string $view = 'filament.resources.student-certificates.class-testimonials';

    #[Url(as: 'classId')]
    public ?int $classId = null;

    #[Url(as: 'year')]
    public ?int $year = null;

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->can(DocumentPermission::VIEW_STUDENT_CERTIFICATES->value)
            && (bool) auth()->user()?->can(DocumentPermission::ISSUE_STUDENT_CERTIFICATES->value);
    }

    public function mount(): void
    {
        if (! $this->classes->has($this->classId)) {
            $this->classId = $this->classes->keys()->first();
        }

        $this->year ??= $this->selectedClass()?->currentSessionYear();
    }

    public function updatedClassId(): void
    {
        $this->year = $this->selectedClass()?->currentSessionYear();
        $this->changeList();
    }

    public function updatedYear(): void
    {
        $this->changeList();
    }

    private function changeList(): void
    {
        unset($this->candidates);
        $this->resetTable();
    }

    /**
     * @return Collection<int, Classes>
     */
    #[Computed]
    public function classes(): Collection
    {
        return Classes::query()
            ->whereIn('id', CertificateSettings::testimonialClassIds())
            ->orderBy('order')
            ->get()
            ->keyBy('id');
    }

    /**
     * The class's students of the session with their result and testimonial.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function candidates(): Collection
    {
        $class = $this->selectedClass();

        return $class && $this->year ? app(ResolveTestimonialClassesAction::class)->forClass($class, $this->year) : collect();
    }

    public function selectedClass(): ?Classes
    {
        return $this->classes->get($this->classId);
    }

    /**
     * Board results are typed in for each student, so these classes are not issued at once.
     */
    public function isBoardClass(): bool
    {
        return CertificateSettings::hasBoardExam($this->selectedClass());
    }

    /**
     * @return array<int, string>
     */
    public function sessionOptions(): array
    {
        $class = $this->selectedClass();

        if ($class === null) {
            return [];
        }

        $latest = $class->currentSessionYear();

        return collect(range($latest, $latest - 5))
            ->mapWithKeys(fn (int $year): array => [$year => $class->sessionLabel($year)])
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issueToAllPassed')
                ->label('Issue to All Passed')
                ->icon('heroicon-o-document-plus')
                ->color('success')
                ->visible(fn (): bool => ! $this->isBoardClass() && $this->waitingCount() > 0)
                ->modalHeading(fn (): string => "{$this->waitingCount()} জনকে প্রশংসাপত্র দেবেন?")
                ->modalDescription('পাস করেছে কিন্তু এখনো প্রশংসাপত্র পায়নি - এমন সবাই পাবে। কারও আচরণ আলাদা হলে আগে তালিকা থেকে তাকে আলাদাভাবে বেছে দিন।')
                ->schema($this->issueFields())
                ->action(fn (array $data) => $this->issue($data)),

            ActionGroup::make(collect(BuildStudentCertificatePdfAction::LANGUAGES)
                ->map(fn (string $name, string $language): Action => Action::make('downloadAll'.ucfirst($language))
                    ->label("Download All ({$name})")
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (): ?string => $this->classId && $this->year ? route('class-testimonials.download', [
                        'class' => $this->classId,
                        'sessionYear' => $this->year,
                        'lang' => $language,
                        'download' => 1,
                    ]) : null))
                ->values()
                ->all())
                ->label('Download All (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->button()
                ->visible(fn (): bool => $this->candidates->contains(fn (array $candidate): bool => $candidate['certificate'] !== null)),
        ];
    }

    private function waitingCount(): int
    {
        return $this->candidates
            ->filter(fn (array $candidate): bool => $candidate['passed'] === true && $candidate['certificate'] === null)
            ->count();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->studentsQuery())
            ->columns([
                TextColumn::make('class_roll')
                    ->label('Roll')
                    ->state(fn (StudentProfile $record): ?int => $this->candidate($record)['roll_no'] ?? null),
                TextColumn::make('user.name')
                    ->label('Name')
                    ->searchable(),
                TextColumn::make('result')
                    ->label('Result')
                    ->badge()
                    ->state(fn (StudentProfile $record): string => match ($this->candidate($record)['passed'] ?? null) {
                        true => 'পাস',
                        false => 'পাস করেনি',
                        null => 'প্রকাশিত ফল নেই',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'পাস' => 'success',
                        'পাস করেনি' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('result_gpa')
                    ->label('GPA')
                    ->state(fn (StudentProfile $record): ?string => ($gpa = $this->candidate($record)['gpa'] ?? null) !== null ? number_format((float) $gpa, 2) : null)
                    ->placeholder('-'),
                TextColumn::make('testimonial')
                    ->label('Testimonial')
                    ->state(fn (StudentProfile $record): ?string => $this->candidate($record)['certificate']?->certificate_no)
                    ->placeholder('দেওয়া হয়নি'),
            ])
            ->recordActions([
                CertificateActions::pdfGroup('PDF', 'Testimonial', fn (StudentProfile $record) => $this->candidate($record)['certificate'] ?? null)
                    ->iconButton()
                    ->tooltip('View / Download')
                    ->visible(fn (StudentProfile $record): bool => ($this->candidate($record)['certificate'] ?? null) !== null),
            ])
            ->toolbarActions([
                BulkAction::make('issueToSelected')
                    ->label('Issue Testimonial')
                    ->icon('heroicon-o-document-plus')
                    ->color('success')
                    ->visible(fn (): bool => ! $this->isBoardClass())
                    ->modalHeading('বেছে নেওয়া শিক্ষার্থীদের প্রশংসাপত্র')
                    ->schema($this->issueFields())
                    ->action(fn (Collection $records, array $data) => $this->issue($data, $records->modelKeys()))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('এই শ্রেণি ও সেশনে কোনো শিক্ষার্থী নেই');
    }

    /**
     * The candidates in the order of the roll they had in this class.
     */
    private function studentsQuery(): Builder
    {
        $ids = $this->candidates->keys();

        return StudentProfile::query()
            ->with('user')
            ->whereIn('id', $ids)
            ->when($ids->isNotEmpty(), fn (Builder $query): Builder => $query->orderByRaw(
                'case id '.$ids->map(fn (int $id, int $position): string => "when {$id} then {$position}")->implode(' ').' end',
            ));
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(StudentProfile $record): array
    {
        return $this->candidates->get($record->id) ?? ['certificate' => null];
    }

    /**
     * @return array<int, mixed>
     */
    private function issueFields(): array
    {
        return [
            TestimonialForm::conductSelect(),
            DatePicker::make('issue_date')
                ->label('দেওয়ার তারিখ')
                ->default(today())
                ->required(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $studentIds
     */
    private function issue(array $data, ?array $studentIds = null): void
    {
        abort_if($this->isBoardClass(), 403);

        ['issued' => $issued, 'skipped' => $skipped] = app(IssueClassTestimonialsAction::class)->handle(
            $this->selectedClass(),
            $this->year,
            ['conduct' => StudentConduct::from(CertificateActions::enumValue($data['conduct'])), 'issue_date' => $data['issue_date']],
            auth()->user(),
            $studentIds,
        );

        unset($this->candidates);

        Notification::make()
            ->title("{$issued} জনকে প্রশংসাপত্র দেওয়া হয়েছে")
            ->body($skipped === [] ? null : count($skipped).' জন বাদ গেছে: '.collect($skipped)
                ->take(5)
                ->map(fn (string $reason, string $student): string => e("{$student} - {$reason}"))
                ->implode('<br>').(count($skipped) > 5 ? '<br>...' : ''))
            ->status($issued > 0 ? 'success' : 'warning')
            ->persistent()
            ->send();
    }
}
