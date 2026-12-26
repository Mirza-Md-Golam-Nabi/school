<?php

namespace App\Filament\Pages;

use App\Actions\BuildClassStudentIdCardsPdfAction;
use App\Actions\QueueStudentIdCardBundleAction;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\StudentIdCardField;
use App\Enums\StudentIdCardValidity;
use App\Enums\StudentStatus;
use App\Filament\Concerns\ConfiguresIdCardFields;
use App\Filament\Concerns\PicksIdCardDesign;
use App\Filament\Concerns\RequiresPermission;
use App\Filament\Concerns\SelectsIdCards;
use App\Models\Classes;
use App\Models\StudentIdCardBundle;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\StudentIdCardLayout;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnitEnum;

class StudentIdCards extends Page
{
    use ConfiguresIdCardFields;
    use PicksIdCardDesign;
    use RequiresPermission;
    use SelectsIdCards;

    protected static function requiredPermission(): BackedEnum
    {
        return ProfilePermission::VIEW_STUDENT_PROFILES;
    }

    protected string $view = 'filament.pages.student-id-cards';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Document Management';

    protected static ?string $navigationLabel = 'Student ID Card';

    protected static ?string $title = 'Student ID Card';

    /**
     * Active classes with their active student counts - read fresh on every
     * render, since a Livewire round trip would drop the counted column.
     *
     * @return Collection<int, Classes>
     */
    public function classes(): Collection
    {
        return Classes::withCount([
            'studentProfiles as active_students_count' => fn ($q) => $q->where('status', StudentStatus::Active),
        ])
            ->active()
            ->orderBy('order')
            ->get();
    }

    /**
     * @return class-string<StudentIdCardLayout>
     */
    protected function idCardLayout(): string
    {
        return StudentIdCardLayout::class;
    }

    /**
     * Every design with its artwork and palette, for the picker's previews.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'classes' => $this->classes(),
            'selectedCountsByClass' => $this->selectedCountsByClass(),
            ...$this->idCardSelectionViewData('student-id-cards.selected.view', 'student-id-cards.selected.download'),
            'allClassesBundle' => StudentIdCardBundle::current(),
            'allClassesCardCount' => app(BuildClassStudentIdCardsPdfAction::class)->allClassesCardCount(),
            ...$this->designPickerViewData(
                BuildClassStudentIdCardsPdfAction::CARD_WIDTH,
                BuildClassStudentIdCardsPdfAction::CARD_HEIGHT,
            ),
        ];
    }

    /**
     * Pick students of one class; those picked in other classes stay picked.
     */
    public function selectStudentsAction(): Action
    {
        return Action::make('selectStudents')
            ->modalHeading(fn (array $arguments): string => 'Select Students - '.Classes::find($arguments['class'] ?? null)?->name)
            ->modalDescription('যাদের ID card লাগবে তাদের টিক দিন। অন্য ক্লাসে আগে যাদের বেছেছেন তারা থেকে যাবে।')
            ->modalSubmitActionLabel('Done')
            ->fillForm(fn (array $arguments): array => [
                'student_ids' => array_values(array_intersect(
                    $this->selectedIds,
                    array_keys($this->studentOptions($arguments)),
                )),
            ])
            ->schema(fn (array $arguments): array => [
                CheckboxList::make('student_ids')
                    ->hiddenLabel()
                    ->options($this->studentOptions($arguments))
                    ->searchable()
                    ->searchPrompt('রোল বা নাম দিয়ে খুঁজুন')
                    ->bulkToggleable()
                    ->columns(['default' => 1, 'sm' => 2]),
            ])
            ->action(fn (array $data, array $arguments) => $this->replaceIdCardSelection(
                array_keys($this->studentOptions($arguments)),
                $data['student_ids'] ?? [],
            ));
    }

    /**
     * The class's active students in roll order, labelled for the picker.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, string>
     */
    private function studentOptions(array $arguments): array
    {
        return StudentProfile::with(['user', 'section'])
            ->active()
            ->where('current_class_id', $arguments['class'] ?? null)
            ->orderBy('roll_no')
            ->get()
            ->mapWithKeys(fn (StudentProfile $student): array => [
                $student->id => "Roll {$student->roll_no} - {$student->user?->name}"
                    .($student->section ? " ({$student->section->name})" : ''),
            ])
            ->all();
    }

    /**
     * How many students are picked in each class, keyed by class ID.
     *
     * @return array<int, int>
     */
    private function selectedCountsByClass(): array
    {
        if ($this->selectedIds === []) {
            return [];
        }

        return StudentProfile::query()
            ->whereKey($this->selectedIds)
            ->pluck('current_class_id')
            ->countBy()
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('configureCardFields')
                ->label('Card Fields')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->modalHeading('ID Card Fields')
                ->modalDescription('কার্ডের সামনে ও পেছনে কোন কোন তথ্য ছাপা হবে তা বেছে নিন। ছবি, নাম, স্কুলের তথ্য, ID নম্বর ও স্বাক্ষর সবসময় থাকে। কোনো student-এর যে তথ্য নেই, সেটা তার কার্ডে বাদ যায়।')
                ->modalSubmitActionLabel('Save')
                ->fillForm(fn (): array => [
                    'front_fields' => array_column(StudentIdCardLayout::frontFields(), 'value'),
                    'front_order' => $this->orderItems(StudentIdCardLayout::frontFields()),
                    'back_fields' => array_column(StudentIdCardLayout::backFields(), 'value'),
                    'back_order' => $this->orderItems(StudentIdCardLayout::backFields()),
                    'validity' => StudentIdCardLayout::validity()->value,
                    'issue_date' => StudentIdCardLayout::issueDate()->toDateString(),
                    'show_qr_code' => StudentIdCardLayout::showsQrCode(),
                ])
                ->schema([
                    $this->cardFieldsCheckboxList('front_fields', 'front_order', 'Front Side', StudentIdCardField::options(), StudentIdCardLayout::MAX_FIELDS_PER_SIDE, StudentIdCardField::descriptions()),
                    $this->cardFieldsOrderRepeater('front_order', 'Front Side Order', StudentIdCardField::options()),
                    $this->cardFieldsCheckboxList('back_fields', 'back_order', 'Back Side', StudentIdCardField::options(), StudentIdCardLayout::MAX_FIELDS_PER_SIDE, StudentIdCardField::descriptions()),
                    $this->cardFieldsOrderRepeater('back_order', 'Back Side Order', StudentIdCardField::options()),
                    Radio::make('validity')
                        ->label('Validity')
                        ->options(StudentIdCardValidity::options())
                        ->descriptions(StudentIdCardValidity::descriptions())
                        ->live()
                        ->required(),
                    DatePicker::make('issue_date')
                        ->label('Issue Date')
                        ->helperText(fn (): string => 'এই তারিখটাই কার্ডে ছাপা হবে, যেমন 01 JAN '.now()->year)
                        ->native(false)
                        ->displayFormat('d M Y')
                        ->visible(fn (Get $get): bool => $get('validity') === StudentIdCardValidity::IssueDate->value)
                        ->required(),
                    $this->cardQrCodeToggle(),
                ])
                ->action(function (array $data): void {
                    StudentIdCardLayout::save(
                        $this->orderedSelection($data['front_fields'] ?? [], $data['front_order'] ?? []),
                        $this->orderedSelection($data['back_fields'] ?? [], $data['back_order'] ?? []),
                        StudentIdCardValidity::from($data['validity']),
                        filled($data['issue_date'] ?? null) ? Carbon::parse($data['issue_date']) : null,
                    );

                    StudentIdCardLayout::saveShowsQrCode((bool) ($data['show_qr_code'] ?? true));

                    Notification::make()
                        ->title('ID card fields saved.')
                        ->success()
                        ->send();
                }),

            Action::make('generateAllClasses')
                ->label(fn (): string => StudentIdCardBundle::current()?->isReady() ? 'Regenerate All (PDF)' : 'Generate All (PDF)')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->requiresConfirmation()
                ->modalIcon(Heroicon::OutlinedDocumentDuplicate)
                ->modalHeading('সব ক্লাসের ID card এক PDF-এ')
                ->modalDescription('সব active ক্লাসের সব active student-এর ID card ব্যাকগ্রাউন্ডে একটা PDF ফাইলে তৈরি হবে, প্রতিটা ক্লাস নতুন পেজ থেকে। শিক্ষার্থী বেশি হলে কয়েক মিনিট লাগতে পারে - এর মধ্যে অন্য কাজ করতে পারেন। তৈরি হলে notification পাবেন, তারপর Download All চাপুন।')
                ->modalSubmitActionLabel('Generate')
                ->visible(fn (): bool => StudentIdCardLayout::hasSubmittedDesign()
                    && app(BuildClassStudentIdCardsPdfAction::class)->allClassesCardCount() > 0)
                ->action(function (): void {
                    /** @var User $user */
                    $user = auth()->user();

                    app(QueueStudentIdCardBundleAction::class)->handle($user);

                    Notification::make()
                        ->title('PDF তৈরি শুরু হয়েছে')
                        ->body('সব ক্লাসের ID card ব্যাকগ্রাউন্ডে তৈরি হচ্ছে। শেষ হলে notification পাবেন।')
                        ->success()
                        ->send();
                }),

            Action::make('downloadAllClasses')
                ->label('Download All')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('student-id-cards.all.download'))
                ->visible(fn (): bool => (bool) StudentIdCardBundle::current()?->isReady()),
        ];
    }
}
