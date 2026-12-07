<?php

use App\Actions\Sms\QueueSmsBatchAction;
use App\Enums\SmsEvent;
use App\Enums\SmsStatus;
use App\Enums\UserType;
use App\Jobs\ReportSmsVendorProblemToCentralJob;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\SmsVendor;
use App\Models\User;
use App\Support\Sms\OutgoingSms;
use Database\Seeders\SmsVendorResponseCodeSeeder;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    $this->seed(SmsVendorResponseCodeSeeder::class);

    config([
        'central.url' => 'https://central.test',
        'central.school_id' => 'school-42',
        'central.secret' => 'test-secret',
    ]);

    $setting = SmsSetting::current();
    $setting->fill(['is_enabled' => true, 'rate_per_sms' => 0.25, 'enabled_events' => array_map(fn (SmsEvent $event) => $event->value, SmsEvent::cases())])->save();
    $setting->forceFill(['balance' => 10])->save();

    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $this->admin = User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true]);
    $this->admin->assignRole('admin');

    $this->vendor = SmsVendor::factory()->create(['name' => 'SMS - 1', 'central_id' => 7, 'api_key' => 'GWpLhBU97XeTKi81nXCe']);
});

/**
 * @param  list<string>  $phones
 */
function sendSmsThroughVendor(array $phones): void
{
    app(QueueSmsBatchAction::class)->handle(array_map(
        fn (string $phone): OutgoingSms => new OutgoingSms($phone, 'Marks: Bangla 75', SmsEvent::ExamSubjectMarks, 1, 'Rahim'),
        $phones,
    ));
}

it('alerts the admins and the central app once when the vendor account refuses every SMS', function () {
    Queue::fake([ReportSmsVendorProblemToCentralJob::class]);
    Http::fake(['*smsapi*' => Http::response([
        'response_code' => 1032,
        'error_message' => 'Your ip 103.147.183.67 not Whitelisted. Please whitelist ip from Phonebook',
    ])]);

    sendSmsThroughVendor(['01711111111', '01822222222', '01933333333']);

    expect(SmsLog::where('status', SmsStatus::Failed)->count())->toBe(3)
        ->and(SmsLog::first()->error_message)->toBe('SMS - 1: [1032] ip Not whitelisted - Your ip 103.147.183.67 not Whitelisted. Please whitelist ip from Phonebook')
        ->and(SmsSetting::current()->currentBalance())->toBe(10.0);

    Notification::assertSentToTimes($this->admin, DatabaseNotification::class, 1);
    Queue::assertPushed(ReportSmsVendorProblemToCentralJob::class, 1);
    Queue::assertPushed(fn (ReportSmsVendorProblemToCentralJob $job): bool => $job->vendorCentralId === 7
        && $job->vendorName === 'SMS - 1'
        && $job->responseCode === '1032'
        && str_contains($job->message, '103.147.183.67'));
});

it('raises a separate alert for a different account problem', function () {
    Queue::fake([ReportSmsVendorProblemToCentralJob::class]);
    Http::fake(['*smsapi*' => Http::sequence()
        ->push(['response_code' => 1032])
        ->push(['response_code' => 1007])]);

    sendSmsThroughVendor(['01711111111']);
    sendSmsThroughVendor(['01822222222']);

    Notification::assertSentToTimes($this->admin, DatabaseNotification::class, 2);
    Queue::assertPushed(ReportSmsVendorProblemToCentralJob::class, 2);
});

it('does not alert anyone when only the number was wrong', function () {
    Queue::fake([ReportSmsVendorProblemToCentralJob::class]);
    Http::fake(['*smsapi*' => Http::response(['response_code' => 1001, 'error_message' => 'Invalid Number'])]);

    sendSmsThroughVendor(['01711111111']);

    expect(SmsLog::sole()->status)->toBe(SmsStatus::Failed);
    Notification::assertNothingSent();
    Queue::assertNotPushed(ReportSmsVendorProblemToCentralJob::class);
});

it('never stores the API key the provider echoes back in its error', function () {
    Queue::fake([ReportSmsVendorProblemToCentralJob::class]);
    Http::fake(['*smsapi*' => Http::response([
        'response_code' => 1011,
        'error_message' => 'user id not found in this GWpLhBU97XeTKi81nXCe key',
    ])]);

    sendSmsThroughVendor(['01711111111']);

    expect(SmsLog::sole()->error_message)->not->toContain('GWpLhBU97XeTKi81nXCe')
        ->toContain('GWpL****');
    Queue::assertPushed(fn (ReportSmsVendorProblemToCentralJob $job): bool => ! str_contains($job->message, 'GWpLhBU97XeTKi81nXCe'));
});

it('still alerts the admins when the school is not linked to the central app', function () {
    Queue::fake([ReportSmsVendorProblemToCentralJob::class]);
    config(['central.url' => '']);
    Http::fake(['*smsapi*' => Http::response(['response_code' => 1032])]);

    sendSmsThroughVendor(['01711111111']);

    Notification::assertSentTo($this->admin, DatabaseNotification::class);
    Queue::assertNotPushed(ReportSmsVendorProblemToCentralJob::class);
});

it('reports the problem to the central app as a signed request', function () {
    Http::fake(['central.test/*' => Http::response(['message' => 'Alert received.'], 201)]);

    (new ReportSmsVendorProblemToCentralJob(7, 'SMS - 1', '1032', '[1032] ip Not whitelisted', '2026-12-08T10:00:00+06:00'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://central.test/api/sms-vendor-alerts'
        && $request->header('X-School-Id')[0] === 'school-42'
        && $request->header('X-Signature')[0] === hash_hmac('sha256', $request->header('X-Timestamp')[0].'.'.$request->body(), 'test-secret')
        && $request['school_id'] === 'school-42'
        && $request['vendor_central_id'] === 7
        && $request['response_code'] === '1032');
});
