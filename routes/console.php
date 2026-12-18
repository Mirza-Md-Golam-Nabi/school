<?php

use App\Console\Commands\CheckLeaveExcess;
use App\Console\Commands\GenerateMonthlyFeeInvoices;
use App\Console\Commands\GenerateMonthlySalaryInvoices;
use App\Console\Commands\MarkAbsentAttendance;
use App\Console\Commands\PrunePdfThumbnails;
use App\Console\Commands\PrunePushNotificationDeliveries;
use App\Console\Commands\PublishScheduledExamResults;
use App\Console\Commands\ResendUnacknowledgedPushNotifications;
use App\Console\Commands\SendCentralStudentReport;
use App\Console\Commands\SyncLeaveAttendance;
use App\Jobs\DeactivateExpiredActingAdminsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Generate monthly fee invoices on the 1st of every month at 7:00 AM
Schedule::command(GenerateMonthlyFeeInvoices::class)->monthlyOn(1, '07:00');

// Generate the current month's teacher/staff salary invoices on the last day
// of the month at 11:00 PM. GenerateMonthlySalaryInvoicesAction defaults month/year
// to "now" when no --month/--year option is passed, so running this on e.g.
// Aug 31 11 PM correctly generates August's invoices, not September's.
// Duplicate generation is already guarded inside the action (skips any
// profile/month/year combination that already has an invoice).
Schedule::command(GenerateMonthlySalaryInvoices::class)->lastDayOfMonth('23:00');

// Close off each school day: mark enrolled people who never punched as absent.
// Runs hourly and is safe to repeat - MarkAbsentForDateAction only acts once the
// school day is over, a device has reported since, and the day has punches, and it
// never touches anyone who already has an attendance row.
Schedule::command(MarkAbsentAttendance::class)->hourly()->withoutOverlapping();

// Write Leave into attendance for approved leave days once each school day is
// over. Hourly and safe to repeat - a day someone attended is never touched,
// and a late-syncing punch still turns a Leave day into Present.
Schedule::command(SyncLeaveAttendance::class)->hourly()->withoutOverlapping();

// Publish the exam results whose scheduled time (an exam's own, or its exam
// type's and session's common one) has come. Every minute so a result goes out
// on time; safe to repeat - each exam is handled once per scheduled time.
Schedule::command(PublishScheduledExamResults::class)->everyMinute()->withoutOverlapping();

// Check leave excess daily at 8:00 AM - creates excess logs for absent employees
Schedule::command(CheckLeaveExcess::class)->dailyAt('08:00');

// Deactivate acting-admin records whose to_date has passed, daily at 12:10 AM
Schedule::job(new DeactivateExpiredActingAdminsJob)->dailyAt('00:10');

// Delete activity log entries older than activitylog.delete_records_older_than_days (730 days), weekly
Schedule::command('activitylog:clean')->weeklyOn(0, '01:00');

// Resend web push notifications not yet acknowledged as received by the device.
// Cadence follows push_notifications.retry_interval_minutes so the schedule and
// the "due for retry" window (see PushNotificationDelivery::scopeDueForRetry)
// never drift out of sync. withoutOverlapping() matters here specifically: a
// bulk event (e.g. publishing a result to hundreds of students at once) can
// take longer to resend than a short interval allows, and this command sends
// each push synchronously - without this guard, the next tick would start
// stacking runs on top of one still in progress.
Schedule::command(ResendUnacknowledgedPushNotifications::class)
    ->cron('*/'.config('push_notifications.retry_interval_minutes').' * * * *')
    ->withoutOverlapping();

// Delete push notification delivery records older than a week, daily -
// the command's own cutoff (created_at < 1 week ago, see
// PrunePushNotificationDeliveries) still decides what gets deleted; running
// daily instead of weekly just sweeps stale rows out sooner after they cross
// that age, rather than letting up to a week's worth pile up between runs.
Schedule::command(PrunePushNotificationDeliveries::class)->dailyAt('02:00');

// Delete cached PDF image thumbnails (see App\Support\PdfImage) not used for
// 30 days, weekly. Each use touches the file, so only thumbnails of replaced
// photos or departed students age out; any deleted one is rebuilt on demand.
Schedule::command(PrunePdfThumbnails::class)->weeklyOn(0, '02:30');

// Report this school's total student count to the central app at midnight on
// the 15th of every month. The central app can also pull the same number at
// any time through GET /api/central/student-report.
Schedule::command(SendCentralStudentReport::class)->monthlyOn(15, '00:00');
