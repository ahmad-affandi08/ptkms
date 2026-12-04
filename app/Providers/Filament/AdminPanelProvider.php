<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EditProfile;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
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
            // Dengan ADMIN_DOMAIN panel berdiri sendiri di akar subdomain; tanpa itu tetap di /admin (lokal, tes).
            // Sementara (refactor): panel lama pindah ke /legacy-admin; layar baru memakai /admin dan akar subdomain.
            ->path('legacy-admin')
            ->login()
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->brandName('KMS Admin')
            ->brandLogo(asset('images/logo-medical.png'))
            ->darkMode(false)
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('favicon.ico'))
            ->colors([
                // Palet manual: 600 persis warna logo (#b83336) supaya tombol utama solid dengan teks putih.
                'primary' => [50 => '#fdf3f3', 100 => '#fbe6e6', 200 => '#f6cccd', 300 => '#ee9fa1', 400 => '#e06a6d', 500 => '#cd4549', 600 => '#b83336', 700 => '#982a2d', 800 => '#7d2629', 900 => '#682427', 950 => '#3a1113'],
                'gray' => Color::Stone,
                'warning' => Color::Orange,
            ])
            ->font('Barlow')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->spa()
            ->unsavedChangesAlerts()
            ->navigationGroups(['Servis', 'Penjualan', 'Stok & Pengiriman', 'Pembelian', 'Piutang', 'Utang Usaha', 'Akuntansi', 'Keuangan', 'SDM', 'Pengaturan SDM', 'Inbox', 'Konten', 'Perusahaan', 'Sistem'])
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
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
