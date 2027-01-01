<?php

namespace App\Providers;

use App\Http\Responses\LogoutResponse;
use App\Models\ActingAdmin;
use App\Models\Attendance;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\FeePayment;
use App\Models\Marksheet;
use App\Models\StaffProfile;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Observers\ActingAdminObserver;
use App\Observers\AttendanceObserver;
use App\Observers\DeviceEnrollmentObserver;
use App\Support\ActivityLogLabelCache;
use App\Support\ClassTeacherAccess;
use App\Support\DateInput;
use App\Support\SchoolSettingStore;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ActivityLogLabelCache::class);
        $this->app->scoped(SchoolSettingStore::class);

        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);
    }

    public function boot(): void
    {
        DateInput::configure();

        // Acting admins are intentionally NOT bypassed here - they get panel
        // access via the super_admin_acting role (see User::canAccessPanel())
        // and their actual permissions come from that role's synced
        // permissions (see ActingAdminRoleSeeder), so the boundary can be
        // tightened or loosened just by editing the seeder.
        Gate::before(function ($user, $_ability) {
            if ($user->hasRole('super-admin')) {
                return true;
            }
        });

        // Student data downloads (class Student List PDF, one student's
        // profile PDF) serve both panels: the admin-panel permission, or the
        // class teacher of that class.
        Gate::define('download-class-students', fn (User $user, Classes $class): bool => ClassTeacherAccess::canSeeStudentsOf($user, $class->id));
        Gate::define('download-student-profile', fn (User $user, StudentProfile $student): bool => ClassTeacherAccess::canSeeStudentsOf($user, $student->current_class_id));

        // A class's monthly student attendance PDF: the admin-panel permission,
        // or the class teacher of that class.
        Gate::define('download-class-attendance-report', fn (User $user, Classes $class): bool => ClassTeacherAccess::canDownloadAttendanceReportOf($user, $class->id));

        // An exam's Schedule PDF: the admin-panel academic permission, or the
        // class teacher of its class.
        Gate::define('download-exam-documents', fn (User $user, Exam $exam): bool => $user->can('view_academic') || ClassTeacherAccess::isClassTeacherOf($user, $exam->class_id));

        // An exam's Tabulation Sheet and Exam Report PDFs: the admin-panel
        // academic permission, the class teacher of its class, or once the
        // result is published any teacher of that class.
        Gate::define('download-exam-results', fn (User $user, Exam $exam): bool => $user->can('view_academic') || ClassTeacherAccess::canSeeResultsOf($user, $exam));

        // One student's marksheet PDF: the admin-panel permission, or whoever
        // may see the marksheet exam's results (exam's Marksheets tab).
        Gate::define('view-marksheet-pdf', fn (User $user, Marksheet $marksheet): bool => $user->can('view_marksheets') || ($marksheet->exam !== null && ClassTeacherAccess::canSeeResultsOf($user, $marksheet->exam)));

        // One student certificate's PDF: the admin-panel permission, or the
        // student's class teacher who may issue certificates.
        Gate::define('view-student-certificate-pdf', fn (User $user, StudentCertificate $certificate): bool => $certificate->student !== null && ClassTeacherAccess::canSeeCertificatesOf($user, $certificate->student));

        // One payment slip (every payment of one batch): the fee payment
        // permission, or the student whose slip it is.
        Gate::define('view-fee-payment-slip', fn (User $user, string $batchId): bool => $user->can('view_fee_payments') || FeePayment::isOwnSlipOf($user, $batchId));

        // A lazy-loaded relation inside a loop is an N+1 query. Outside
        // production it throws, so it is caught in development and tests.
        Model::preventLazyLoading(! $this->app->isProduction());

        Attendance::observe(AttendanceObserver::class);
        ActingAdmin::observe(ActingAdminObserver::class);

        StudentProfile::observe(DeviceEnrollmentObserver::class);
        TeacherProfile::observe(DeviceEnrollmentObserver::class);
        StaffProfile::observe(DeviceEnrollmentObserver::class);

        // A renamed/removed record must not keep being logged under its old
        // label for the rest of the request - see ActivityLogLabelCache.
        foreach (ActivityLogLabelCache::SOURCE_MODELS as $sourceModel) {
            Event::listen(
                ["eloquent.updated: {$sourceModel}", "eloquent.deleted: {$sourceModel}", "eloquent.restored: {$sourceModel}"],
                fn () => $this->app->make(ActivityLogLabelCache::class)->flush(),
            );
        }

        // Login/Logout/Failed-login activity logging is handled by
        // App\Listeners\Log*Login/Logout, auto-discovered from app/Listeners
        // - do not also register them here, or events fire twice.
    }
}
