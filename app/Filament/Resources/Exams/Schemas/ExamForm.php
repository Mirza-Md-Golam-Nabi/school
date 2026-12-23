<?php

namespace App\Filament\Resources\Exams\Schemas;

use App\Actions\ResolveExamResultSources;
use App\Enums\ClassLevel;
use App\Enums\ExamNotificationChannel;
use App\Enums\ExamNotificationKind;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\ResultPublishSchedule;
use App\Models\ResultRule;
use App\Support\AcademicSession;
use Carbon\CarbonInterface;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class ExamForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('exam_type_id')
                    ->label('Exam Type')
                    ->options(fn () => ExamType::pluck('name', 'id'))
                    ->searchable()
                    ->required(),

                Select::make('class_id')
                    ->label('Class')
                    ->options(fn () => Classes::pluck('name', 'id'))
                    ->multiple(fn (string $operation): bool => $operation === 'create')
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state, string $operation): void {
                        if ($operation === 'create') {
                            $set('session_year', self::currentSessionYearFor($state));
                        }
                    })
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (self::mixesDifferentCurrentSessions($value)) {
                            $fail('এখন কলেজ আর স্কুলের চলতি সেশন আলাদা - কলেজের (একাদশ-দ্বাদশ) ক্লাসগুলোর পরীক্ষা আলাদা করে তৈরি করুন।');
                        }
                    })
                    ->required(),

                Select::make('session_year')
                    ->label('Session Year')
                    ->options(fn (Get $get): array => AcademicSession::optionsFor(self::sessionLevelFor($get('class_id'))))
                    ->default(fn (): int => AcademicSession::currentYearFor())
                    ->required(),

                Toggle::make('is_published')
                    ->label('Published')
                    ->helperText('Published হলে students দেখতে পাবে')
                    ->default(false)
                    ->live(),

                self::scheduledPublishAtField(),

                DatePicker::make('result_published_on')
                    ->label('Result Published On')
                    ->helperText('মার্কশিট, টেবুলেশন শিট ও রেজাল্ট রিপোর্টে "Result Published: ..." হিসেবে ছাপা হয়। পাবলিশের আগে মার্কশিট প্রিন্ট করলে এখানে তারিখ দিন - ফাঁকা থাকলে শিডিউলের তারিখ ছাপা হয়। এখানে দেওয়া তারিখ পাবলিশের সময় বদলায় না; ফাঁকা থাকলে পাবলিশের সময় নিজে বসে (শিডিউলে হলে শিডিউলের তারিখ, হাতে হলে সেই দিন)।')
                    ->native(false)
                    ->displayFormat('j F Y')
                    ->nullable()
                    ->visibleOn('edit'),

                DatePicker::make('start_date')
                    ->label('Start Date')
                    ->required()
                    ->before('end_date'),

                DatePicker::make('end_date')
                    ->label('End Date')
                    ->required()
                    ->after('start_date'),

                self::resultRuleSection(),

                Section::make('Notification Settings')
                    ->description('এই পরীক্ষার মার্ক ও রেজাল্ট কোন মাধ্যমে ছাত্র/অভিভাবককে যাবে। SMS যায় অভিভাবকের নম্বরে, আর SMS Settings-এ সেই event চালু থাকতে হয়।')
                    ->collapsible()
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        self::channelsField('subject_marks_channels', 'বিষয়ভিত্তিক মার্ক', ExamNotificationKind::SubjectMarks, [ExamNotificationChannel::Push])
                            ->helperText('বিষয়ের তালিকা থেকে "Send Marks" চাপলে এই মাধ্যমগুলো বাছাই করা থাকবে।'),

                        self::channelsField('result_channels', 'সম্পূর্ণ রেজাল্ট', ExamNotificationKind::Result, [ExamNotificationChannel::Push, ExamNotificationChannel::Sms])
                            ->helperText('"Send Result" চাপলে বা publish করার সময় এই মাধ্যমগুলোতে যাবে।'),

                        Toggle::make('notify_result_on_publish')
                            ->label('Publish করার সময় রেজাল্ট নিজে থেকে পাঠাও')
                            ->helperText('বন্ধ রাখলে publish-এর পর "Send Result" চেপে নিজে পাঠাতে হবে। Rankings calculate করা না থাকলে শুধু "রেজাল্ট প্রকাশিত হয়েছে" push যাবে।')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * For an exam whose result a rule makes (e.g. Half Yearly = Tutorial +
     * Half Yearly + Attendance): which exams of the rule's parts count, and
     * the dates whose attendance counts. Shown until the admin saves their
     * own choice, the defaults are what the calculation would use anyway.
     */
    private static function resultRuleSection(): Section
    {
        $rule = fn (?Exam $record): ?ResultRule => $record ? ResultRule::forExam($record)?->load('components') : null;
        $sources = app(ResolveExamResultSources::class);
        $examTypeIds = fn (ResultRule $rule): array => $rule->components->pluck('exam_type_id')->filter()->all();

        return Section::make(__('Result Rule'))
            ->description(fn (?Exam $record): ?string => ($resultRule = $rule($record))
                ? __("This exam's result is made by the rule \":rule\": :parts.", ['rule' => $resultRule->name, 'parts' => $resultRule->componentsSummary()])
                : null)
            ->visible(fn (?Exam $record, string $operation): bool => $operation === 'edit' && $rule($record) !== null)
            ->collapsible()
            ->columns(['default' => 1, 'md' => 2])
            ->columnSpanFull()
            ->schema([
                CheckboxList::make('result_source_exam_ids')
                    ->label(__('Exams that count in this result'))
                    ->helperText(__("Tick the exams (e.g. which Tutorials) whose marks go into this result. At first, the exams held on or before this exam's start date are ticked."))
                    ->options(fn (?Exam $record): array => ($resultRule = $rule($record)) ? $sources->options($record, $examTypeIds($resultRule)) : [])
                    ->visible(fn (?Exam $record): bool => ($resultRule = $rule($record)) !== null && $sources->options($record, $examTypeIds($resultRule)) !== [])
                    ->afterStateHydrated(function (CheckboxList $component, ?Exam $record) use ($rule, $sources, $examTypeIds): void {
                        $resultRule = $rule($record);

                        if ($resultRule && $record->result_source_exam_ids === null) {
                            $component->state(array_map('strval', $sources->defaultExamIds($record, $examTypeIds($resultRule))));
                        }
                    })
                    ->columns(['default' => 1, 'md' => 2])
                    ->bulkToggleable()
                    ->columnSpanFull(),

                Toggle::make('combined_marks_entry')
                    ->label(__("Enter these exams' marks on this exam's Enter Marks page"))
                    ->helperText(__("The ticked exams (e.g. Tutorial-1, Tutorial-2) get columns of their own beside this exam's marks, on the Enter Marks page and in its Excel file. The marks are still saved in their own exams. On publishing this exam, they are published too."))
                    ->visible(fn (?Exam $record): bool => ($resultRule = $rule($record)) !== null && $sources->options($record, $examTypeIds($resultRule)) !== [])
                    ->columnSpanFull(),

                DatePicker::make('attendance_from')
                    ->label(__('Attendance counted from'))
                    ->helperText(__('First day whose attendance counts. At first: the first day of the session.'))
                    ->visible(fn (?Exam $record): bool => (bool) $rule($record)?->hasCalculatedAttendanceComponent())
                    ->afterStateHydrated(function (DatePicker $component, ?Exam $record) use ($sources): void {
                        if ($record && $record->attendance_from === null) {
                            $component->state($sources->attendanceFrom($record)->toDateString());
                        }
                    })
                    ->required(fn (?Exam $record): bool => (bool) $rule($record)?->hasCalculatedAttendanceComponent())
                    ->beforeOrEqual('attendance_to'),

                DatePicker::make('attendance_to')
                    ->label(__('Attendance counted to'))
                    ->helperText(__('Last day whose attendance counts. At first: the day before the exam starts. A total written on the Attendance Totals page is used instead, where there is one.'))
                    ->visible(fn (?Exam $record): bool => (bool) $rule($record)?->hasCalculatedAttendanceComponent())
                    ->afterStateHydrated(function (DatePicker $component, ?Exam $record) use ($sources): void {
                        if ($record && $record->attendance_to === null) {
                            $component->state($sources->attendanceTo($record)->toDateString());
                        }
                    })
                    ->required(fn (?Exam $record): bool => (bool) $rule($record)?->hasCalculatedAttendanceComponent())
                    ->afterOrEqual('attendance_from'),
            ]);
    }

    /**
     * While SMS (or this kind's event) is off in SMS Settings the SMS box is
     * not shown, and an SMS choice the exam already has is kept on save.
     *
     * @param  list<ExamNotificationChannel>  $defaults  Used while the exam has no choice stored.
     */
    private static function channelsField(string $name, string $label, ExamNotificationKind $kind, array $defaults): CheckboxList
    {
        $defaultValues = array_map(fn (ExamNotificationChannel $channel): string => $channel->value, $defaults);
        $isSmsHidden = ! in_array(ExamNotificationChannel::Sms, ExamNotificationChannel::availableFor($kind), true);
        $withoutSms = fn (array $values): array => $isSmsHidden ? array_values(array_diff($values, [ExamNotificationChannel::Sms->value])) : $values;

        return CheckboxList::make($name)
            ->label($label)
            ->options(collect(ExamNotificationChannel::availableFor($kind))->mapWithKeys(fn (ExamNotificationChannel $channel): array => [$channel->value => $channel->getLabel()])->all())
            ->default($withoutSms($defaultValues))
            ->afterStateHydrated(function (CheckboxList $component, ?Exam $record) use ($name, $defaultValues, $withoutSms): void {
                if ($record !== null) {
                    $component->state($withoutSms(array_map('strval', (array) ($record->getAttribute($name) ?? $defaultValues))));
                }
            })
            ->dehydrateStateUsing(function (?array $state, ?Exam $record) use ($name, $defaultValues, $isSmsHidden): array {
                $state = array_values($state ?? []);
                $saved = $record === null ? $defaultValues : (array) ($record->getAttribute($name) ?? $defaultValues);

                return $isSmsHidden && in_array(ExamNotificationChannel::Sms->value, $saved, true)
                    ? [...$state, ExamNotificationChannel::Sms->value]
                    : $state;
            });
    }

    /**
     * The session running today for the selected class(es) - the first
     * selected class decides when several are picked.
     */
    public static function currentSessionYearFor(mixed $classIds): int
    {
        return AcademicSession::currentYearFor(self::selectedClasses($classIds)->first());
    }

    /**
     * College when every selected class is a college class, so the session
     * options read "2026-27"; otherwise school sessions.
     */
    private static function sessionLevelFor(mixed $classIds): Classes|ClassLevel|null
    {
        $classes = self::selectedClasses($classIds);

        // One class labels its own sessions (Class 12 → "2025-26" batch).
        if ($classes->count() === 1) {
            return $classes->first();
        }

        return $classes->isNotEmpty() && $classes->every(fn (Classes $class): bool => $class->isCollege())
            ? ClassLevel::College
            : null;
    }

    /**
     * Between January and June the college session (started last July) and
     * the school session differ, so one session year cannot fit both.
     */
    private static function mixesDifferentCurrentSessions(mixed $classIds): bool
    {
        return self::selectedClasses($classIds)
            ->map(fn (Classes $class): int => $class->currentSessionYear())
            ->unique()
            ->count() > 1;
    }

    /**
     * @return Collection<int, Classes>
     */
    private static function selectedClasses(mixed $classIds): Collection
    {
        $classIds = array_filter((array) $classIds);

        return $classIds === [] ? new Collection : Classes::whereKey($classIds)->get();
    }

    /**
     * This class's own result publish time, instead of the exam type's and
     * session's common one (Result Publish Schedule). Hidden once published.
     */
    private static function scheduledPublishAtField(): DateTimePicker
    {
        return DateTimePicker::make('scheduled_publish_at')
            ->label('Scheduled Publish At (this class)')
            ->helperText(fn (Get $get, ?Exam $record): string => self::scheduledPublishHelperText($get, $record))
            ->native(false)
            ->seconds(false)
            ->nullable()
            ->rule(fn (?Exam $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if (blank($value)) {
                    return;
                }

                $publishAt = Carbon::parse($value);
                $isUnchanged = $record?->scheduled_publish_at !== null && $record->scheduled_publish_at->eq($publishAt);

                if (! $isUnchanged && $publishAt->lte(now())) {
                    $fail('ভবিষ্যতের একটা সময় দিন।');
                }
            })
            ->visible(fn (Get $get): bool => ! $get('is_published'));
    }

    private static function scheduledPublishHelperText(Get $get, ?Exam $record): string
    {
        $commonSchedule = filled($get('exam_type_id')) && filled($get('session_year'))
            ? ResultPublishSchedule::query()
                ->where('exam_type_id', $get('exam_type_id'))
                ->where('session_year', $get('session_year'))
                ->first()
            : null;

        $text = $commonSchedule !== null
            ? 'ফাঁকা রাখলে সাধারণ শিডিউল অনুযায়ী '.self::formatPublishAt($commonSchedule->publish_at).'-এ পাবলিশ হবে।'
            : 'ফাঁকা রাখলে নিজে থেকে পাবলিশ হবে না - এই পরীক্ষার কোনো সাধারণ শিডিউল (Result Publish Schedule) নেই।';

        $text .= ' সময় হলে মার্কস এন্ট্রি বাকি থাকলে রেজাল্ট আটকে যাবে।';

        if ($record?->isScheduledPublishBlocked()) {
            $text = '⚠ '.self::formatPublishAt($record->scheduled_publish_blocked_for).'-এ মার্কস বাকি থাকায় রেজাল্ট আটকে আছে - মার্কস শেষ করে Published চালু করুন, অথবা নতুন সময় দিন। '.$text;
        }

        return $text;
    }

    private static function formatPublishAt(CarbonInterface $publishAt): string
    {
        return $publishAt->format('d M Y, h:i A');
    }
}
