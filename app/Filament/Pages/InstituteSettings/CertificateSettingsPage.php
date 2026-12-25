<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Enums\CertificateWording;
use App\Enums\MarksheetOrientation;
use App\Enums\StudentCertificateType;
use App\Models\Classes;
use App\Models\SchoolSetting;
use App\Support\CertificateSettings;
use App\Support\CertificateText;
use BackedEnum;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * What the studentship certificate and testimonial are called and say, who
 * gets a testimonial, and whether unpaid fees block them.
 */
class CertificateSettingsPage extends InstituteSettingsPage
{
    private const LANGUAGES = ['bn' => 'বাংলা', 'en' => 'English'];

    protected static ?string $slug = 'institute-settings/certificates';

    protected static ?string $navigationLabel = 'Certificate Settings';

    protected static ?string $title = 'Certificate Settings';

    protected static ?int $navigationSort = 7;

    protected function formState(): array
    {
        $state = [
            CertificateSettings::TESTIMONIAL_CLASSES_SETTING => CertificateSettings::testimonialClassIds(),
            CertificateSettings::SHOW_GPA_SETTING => CertificateSettings::showsGpa(),
            CertificateSettings::BLOCK_ON_DUES_SETTING => CertificateSettings::blocksOnDues(),
        ];

        foreach (StudentCertificateType::cases() as $type) {
            $state[CertificateSettings::orientationKey($type)] = CertificateSettings::orientation($type)->value;

            foreach (array_keys(self::LANGUAGES) as $language) {
                $state[CertificateSettings::titleKey($type, $language)] = CertificateSettings::title($type, $language);
            }
        }

        foreach (CertificateWording::cases() as $wording) {
            foreach (array_keys(self::LANGUAGES) as $language) {
                $state[CertificateSettings::wordingKey($wording, $language)] = CertificateSettings::wording($wording, $language);
            }
        }

        return $state;
    }

    protected function formComponents(): array
    {
        return [
            Section::make('Certificate Rules')
                ->schema([
                    Select::make(CertificateSettings::TESTIMONIAL_CLASSES_SETTING)
                        ->label('Testimonial Classes')
                        ->multiple()
                        ->options(fn (): array => Classes::query()->orderBy('order')->pluck('name', 'id')->all())
                        ->required()
                        ->helperText('কোন কোন শ্রেণি পাস করলে প্রশংসাপত্র দেওয়া যাবে।'),
                    Toggle::make(CertificateSettings::SHOW_GPA_SETTING)
                        ->label('Show GPA on Testimonial')
                        ->helperText('স্কুলের পরীক্ষার নাম ও জিপিএ প্রশংসাপত্রে ছাপা হবে। বোর্ড পরীক্ষার ফল দিলে সেটার জিপিএ সবসময় ছাপা হয়।'),
                    Toggle::make(CertificateSettings::BLOCK_ON_DUES_SETTING)
                        ->label('Block Certificates While Fees Are Due')
                        ->helperText('চালু করলে বকেয়া ফি থাকা শিক্ষার্থীকে প্রত্যয়নপত্র বা প্রশংসাপত্র দেওয়া যাবে না। বন্ধ থাকলে শুধু সতর্কবার্তা দেখায়। TC-তে এর প্রভাব নেই।'),
                ]),

            ...array_map(self::typeSection(...), StudentCertificateType::cases()),

            Section::make('Certificate Text')
                ->description('কাগজে কী লেখা থাকবে। {নাম}-এর মতো শব্দের জায়গায় শিক্ষার্থীর তথ্য বসে। [ ] বন্ধনীর ভেতরের কোনো তথ্য প্রোফাইলে না থাকলে বন্ধনীর পুরো অংশ বাদ যায়। কোনো ঘর খালি করে সেভ করলে শুরুর লেখা ফিরে আসে। পরিবর্তন শুধু এরপর দেওয়া কাগজে প্রযোজ্য।')
                ->schema([
                    ...array_map(self::wordingSection(...), CertificateWording::cases()),
                ]),
        ];
    }

    private static function typeSection(StudentCertificateType $type): Section
    {
        return Section::make($type->getLabel())
            ->columns(3)
            ->schema([
                ...collect(self::LANGUAGES)
                    ->map(fn (string $name, string $language): TextInput => TextInput::make(CertificateSettings::titleKey($type, $language))
                        ->label("Paper Name ({$name})")
                        ->placeholder($type->defaultTitle($language))
                        ->maxLength(80))
                    ->values()
                    ->all(),
                Select::make(CertificateSettings::orientationKey($type))
                    ->label('Page Orientation')
                    ->options(MarksheetOrientation::class)
                    ->selectablePlaceholder(false)
                    ->required(),
            ]);
    }

    private static function wordingSection(CertificateWording $wording): Section
    {
        return Section::make($wording->getLabel())
            ->collapsed()
            ->schema(collect(self::LANGUAGES)
                ->map(fn (string $name, string $language): Textarea => Textarea::make(CertificateSettings::wordingKey($wording, $language))
                    ->label($name)
                    ->rows(8)
                    ->maxLength(3000)
                    ->helperText('যে শব্দগুলো ব্যবহার করা যায়: '.collect($wording->words())
                        ->map(fn (string $word): string => '{'.($language === 'bn' ? CertificateText::WORDS[$word] : $word).'}')
                        ->implode(' '))
                    ->rule(fn (): Closure => self::checkText($wording)))
                ->values()
                ->all());
    }

    /**
     * Catches a mistyped word or an unclosed [ before it is printed.
     */
    private static function checkText(CertificateWording $wording): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($wording): void {
            $wrongWords = CertificateText::wordsNotIn((string) $value, $wording->words());

            if ($wrongWords !== []) {
                $fail('এই শব্দ এখানে ব্যবহার করা যায় না: '.collect($wrongWords)->map(fn (string $word): string => '{'.$word.'}')->implode(', '));
            }

            foreach ([['[', ']'], ['{', '}']] as [$open, $close]) {
                if (substr_count((string) $value, $open) !== substr_count((string) $value, $close)) {
                    $fail("যতগুলো {$open} আছে, ততগুলো {$close} থাকতে হবে।");
                }
            }
        };
    }

    protected function saveSettings(array $data): void
    {
        SchoolSetting::set(CertificateSettings::TESTIMONIAL_CLASSES_SETTING, json_encode(array_map(intval(...), array_values($data[CertificateSettings::TESTIMONIAL_CLASSES_SETTING]))));

        foreach ([CertificateSettings::SHOW_GPA_SETTING, CertificateSettings::BLOCK_ON_DUES_SETTING] as $key) {
            SchoolSetting::set($key, ($data[$key] ?? false) ? '1' : '0');
        }

        foreach (StudentCertificateType::cases() as $type) {
            $orientation = $data[CertificateSettings::orientationKey($type)];
            SchoolSetting::set(CertificateSettings::orientationKey($type), $orientation instanceof BackedEnum ? $orientation->value : $orientation);

            foreach (array_keys(self::LANGUAGES) as $language) {
                self::saveText(CertificateSettings::titleKey($type, $language), $data, $type->defaultTitle($language));
            }
        }

        foreach (CertificateWording::cases() as $wording) {
            foreach (array_keys(self::LANGUAGES) as $language) {
                self::saveText(CertificateSettings::wordingKey($wording, $language), $data, $wording->defaultText($language));
            }
        }
    }

    /**
     * Text left as the default is kept blank, so a later better default still reaches the school.
     *
     * @param  array<string, mixed>  $data
     */
    private static function saveText(string $key, array $data, string $default): void
    {
        $text = trim(str_replace("\r\n", "\n", (string) ($data[$key] ?? '')));

        SchoolSetting::set($key, $text === $default ? '' : $text);
    }

    /**
     * Show the default text again in a box that was saved blank.
     */
    protected function afterSave(): void
    {
        $this->form->fill($this->formState());
    }
}
