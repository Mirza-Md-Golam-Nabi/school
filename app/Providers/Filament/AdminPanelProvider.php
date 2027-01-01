<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\Auth\EditProfile;
use App\Filament\Admin\Pages\Auth\Login;
use App\Filament\Admin\Pages\Auth\RequestPasswordReset;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Pages\InstituteSettings\InstituteSettingsPage;
use App\Filament\Plugins\FeatureSearchPlugin;
use App\Filament\Plugins\FeePaymentSlipPlugin;
use App\Filament\Plugins\PushNotificationPlugin;
use App\Filament\Plugins\PwaInstallPlugin;
use App\Http\Middleware\SetLocale;
use App\Support\QuestionBankConnection;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/theme.css')
            ->databaseTransactions()
            ->databaseNotifications()
            ->globalSearch(false)
            ->login(Login::class)
            ->passwordReset(RequestPasswordReset::class)
            ->emailVerification()
            ->emailChangeVerification()
            ->profile(EditProfile::class, isSimple: false)
            ->userMenuItems([
                'profile' => fn (Action $action) => $action
                    ->label(auth()->user()->name),
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<link rel="manifest" href="/manifest/admin.json">',
            )
            ->plugin(PwaInstallPlugin::make())
            ->plugin(FeePaymentSlipPlugin::make())
            ->plugin(PushNotificationPlugin::make())
            ->plugin(FeatureSearchPlugin::make())
            ->renderHook(
                PanelsRenderHook::USER_MENU_PROFILE_AFTER,
                fn (): string => view('filament.shared.locale-switcher')->render(),
            )
            ->navigationGroups([
                'Academic Structure',
                'Attendance',
                'User Profile',
                'Fee & Finance',
                'Communication',
                'SMS',
                'Document Management',
                'HR & Staff Management',
                'Salary Management',
                'Fund Management',
                'User Management',
                'Activity Log',
                'Institute Settings',
            ])
            ->navigationItems([
                QuestionBankConnection::navigationItem('school'),
                InstituteSettingsPage::parentNavigationItem(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                //
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                SetLocale::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
