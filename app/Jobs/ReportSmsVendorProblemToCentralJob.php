<?php

namespace App\Jobs;

use App\Support\CentralSignature;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/**
 * Tells the central app that an SMS vendor account refused this school's SMS
 * for an account-level reason, so its owner can fix the account. Signed like
 * every other report (X-School-Id, X-Timestamp, X-Signature). Retrying is
 * safe: the central app counts a repeat of an open alert instead of adding one.
 */
class ReportSmsVendorProblemToCentralJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly ?int $vendorCentralId,
        public readonly string $vendorName,
        public readonly ?string $responseCode,
        public readonly string $message,
        public readonly string $occurredAt,
    ) {}

    public function handle(): void
    {
        if (blank(config('central.url')) || ! CentralSignature::isConfigured()) {
            return;
        }

        $body = json_encode([
            'school_id' => (string) config('central.school_id'),
            'vendor_central_id' => $this->vendorCentralId,
            'vendor_name' => $this->vendorName,
            'response_code' => $this->responseCode,
            'message' => mb_substr($this->message, 0, 1000),
            'occurred_at' => $this->occurredAt,
        ]);
        $timestamp = (string) now()->timestamp;

        Http::withHeaders([
            'X-School-Id' => (string) config('central.school_id'),
            'X-Timestamp' => $timestamp,
            'X-Signature' => CentralSignature::sign($timestamp, $body),
        ])
            ->withBody($body, 'application/json')
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(20)
            ->post(config('central.url').config('central.sms_vendor_alert_path'))
            ->throw();
    }
}
