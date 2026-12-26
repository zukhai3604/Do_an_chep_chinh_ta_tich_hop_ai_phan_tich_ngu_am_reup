<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsIconAlias;
use App\Enums\NavigationGroup;
use Filament\Actions\Action;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\ViewProfile;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('cms')
            ->path('cms')
            ->login()
            ->brandName('VuiLe Admin')
            ->profile(ViewProfile::class, isSimple: false)
            ->authenticatedRoutes(function (Panel $panel): void {
                Route::name('auth.')->group(function () use ($panel): void {
                    EditProfile::registerRoutes($panel);
                });
            })
            ->userMenuItems([
                'profile' => fn (Action $action) => $action
                    ->label(fn (): string => Filament::getUserName(Filament::auth()->user()) ?? 'Tài khoản')
                    ->icon('heroicon-o-user-circle'),
            ])
            ->unsavedChangesAlerts()
            ->spa()
            ->colors([
                'primary' => Color::hex('#4B2E2B'),
            ])
            ->sidebarCollapsibleOnDesktop()
            ->icons([
                PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON => Heroicon::OutlinedBars3,
                PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON_RTL => Heroicon::OutlinedBars3,
                PanelsIconAlias::SIDEBAR_EXPAND_BUTTON => Heroicon::OutlinedBars3,
                PanelsIconAlias::SIDEBAR_EXPAND_BUTTON_RTL => Heroicon::OutlinedBars3,
            ])
            ->navigationGroups([
                NavigationGroup::class,
            ])
            ->renderHook(
                \Filament\View\PanelsRenderHook::STYLES_AFTER,
                fn (): string => \Illuminate\Support\Facades\Blade::render('@vite([\'resources/css/filament-custom.css\', \'resources/css/cms-overrides.css\', \'resources/css/dashboard-insights.css\'])'),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([

            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
