<?php

namespace App\Actions\Sms;

use App\Filament\Resources\SmsLogs\SmsLogResource;
use App\Jobs\ReportSmsVendorProblemToCentralJob;
use App\Models\SmsVendor;
use App\Support\CentralSignature;
use App\Support\Sms\SmsAlertRecipients;
use App\Support\Sms\SmsSendResult;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

class ReportSmsVendorProblemAction
{
    /**
     * A vendor refused an SMS for an account-level reason (IP not
     * whitelisted, wrong API key, no balance...), so every SMS through it
     * fails until the account is fixed - which only the central app's owner
     * can do. Tells this school's admins in the panel and reports it to the
     * central app, at most once per vendor and code per alert window, so a
     * failing batch of hundreds of SMS raises a single alert.
     *
     * @return bool whether an alert went out (false while one is already recent)
     */
    public function handle(SmsVendor $vendor, SmsSendResult $result): bool
    {
        $cacheKey = "sms:vendor-problem:{$vendor->id}:".($result->responseCode ?? '-');

        if (! Cache::add($cacheKey, true, now()->addMinutes((int) config('sms.vendor_problem_alert_minutes')))) {
            return false;
        }

        $reportsToCentral = filled(config('central.url')) && CentralSignature::isConfigured();
        $reason = (string) $result->error;

        $recipients = SmsAlertRecipients::get();

        if ($recipients->isNotEmpty()) {
            Notification::make()
                ->danger()
                ->title('SMS provider-এ সমস্যা - SMS যাচ্ছে না')
                ->body("{$vendor->name}: {$reason}। এটা ঠিক না হওয়া পর্যন্ত এই provider দিয়ে কোনো নাম্বারেই SMS যাবে না, প্রতিটা SMS-এর খরচ ব্যালেন্সে ফেরত আসবে।"
                    .($reportsToCentral ? ' '.config('central.platform_name').'-কে স্বয়ংক্রিয়ভাবে জানানো হয়েছে।' : ''))
                ->actions([
                    Action::make('smsLogs')
                        ->label('SMS Logs')
                        ->url(SmsLogResource::getUrl('index', panel: 'admin')),
                ])
                ->sendToDatabase($recipients);
        }

        if ($reportsToCentral) {
            ReportSmsVendorProblemToCentralJob::dispatch($vendor->central_id === null ? null : (int) $vendor->central_id, $vendor->name, $result->responseCode, $reason, now()->toIso8601String());
        }

        return true;
    }
}
