<?php

namespace App\Models;

use App\Enums\SmsEvent;
use App\Enums\SmsLanguage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * This school's SMS configuration - a single row. `balance` is the school's
 * own prepaid SMS balance (taka), never the provider account's real balance;
 * it only changes through SmsWallet so every change lands in the ledger.
 */
class SmsSetting extends Model
{
    use LogsActivity;

    protected $fillable = [
        'is_enabled',
        'rate_per_sms',
        'enabled_events',
        'templates',
        'language',
    ];

    protected $casts = [
        'language' => SmsLanguage::class,
        'is_enabled' => 'boolean',
        'rate_per_sms' => 'decimal:4',
        'balance' => 'decimal:4',
        'enabled_events' => 'array',
        'templates' => 'array',
    ];

    public static function current(): self
    {
        return self::firstOrCreate([], [
            'is_enabled' => false,
            'rate_per_sms' => 0,
            'enabled_events' => [],
            'templates' => [],
        ]);
    }

    /**
     * Whether SMS should go out for this event: the master switch is on, a
     * rate is set, and the admin ticked the event.
     */
    public function isEventEnabled(SmsEvent $event): bool
    {
        return $this->is_enabled
            && $this->ratePerSms() > 0
            && in_array($event->value, $this->enabled_events ?? [], true);
    }

    public function template(SmsEvent $event): string
    {
        $template = trim((string) ($this->templates[$event->value] ?? ''));

        return $template !== '' ? $template : $event->defaultTemplate($this->smsLanguage());
    }

    /**
     * The language of the school's default SMS templates.
     */
    public function smsLanguage(): SmsLanguage
    {
        return $this->language instanceof SmsLanguage ? $this->language : (SmsLanguage::tryFrom((string) $this->language) ?? SmsLanguage::Bangla);
    }

    /**
     * The event's template with its placeholders filled in. Line breaks the
     * admin typed into the template stay (blank lines squeezed to one);
     * spaces and line breaks inside a value become single spaces. In a
     * template of several lines, a line holding an optional placeholder
     * that has no value (a subject without practical) is left out.
     *
     * @param  array<string, string|int|float|null>  $values  Placeholder name (without braces) => value.
     * @param  list<string>  $optionalKeys  Placeholder names whose line is dropped when empty.
     */
    public function render(SmsEvent $event, array $values, array $optionalKeys = []): string
    {
        $replacements = ['{school}' => (string) SchoolSetting::get('school_name', '')];

        foreach ($values as $key => $value) {
            $replacements['{'.$key.'}'] = trim((string) preg_replace('/\s+/u', ' ', (string) $value));
        }

        $emptyOptionals = collect($optionalKeys)
            ->filter(fn (string $key): bool => ($replacements['{'.$key.'}'] ?? '') === '')
            ->map(fn (string $key): string => '{'.$key.'}')
            ->all();

        $lines = preg_split('/\R/u', $this->template($event));
        $isMultiLine = count(array_filter($lines, fn (string $line): bool => trim($line) !== '')) > 1;

        $rendered = collect($lines)
            ->reject(fn (string $line): bool => $isMultiLine && Str::contains($line, $emptyOptionals))
            ->map(fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', strtr($line, $replacements))))
            ->implode("\n");

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $rendered));
    }

    public function ratePerSms(): float
    {
        return (float) $this->rate_per_sms;
    }

    public function currentBalance(): float
    {
        return (float) $this->balance;
    }

    /**
     * How many SMS parts the given amount (default: the current balance) pays for.
     */
    public function smsCountFor(?float $amount = null): int
    {
        $rate = $this->ratePerSms();

        if ($rate <= 0) {
            return 0;
        }

        // A tiny epsilon keeps 10.00 / 0.25 from flooring to 39 on float error.
        return (int) floor((($amount ?? $this->currentBalance()) / $rate) + 1e-9);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['is_enabled', 'rate_per_sms', 'enabled_events', 'templates'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('sms_setting')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName).' SMS settings.');
    }
}
