<?php

namespace App\Providers\Filament;

use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use App\Filament\Widgets\FgStockLevelWidget;
use App\Filament\Widgets\MaterialStockLevelWidget;
use App\Filament\Widgets\OeeGaugeWidget;
use App\Filament\Widgets\OpenPoSummaryWidget;
use App\Filament\Widgets\PocustomerStatusSummary;
use App\Filament\Widgets\StockAlertWidget;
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
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Honicel ERP')
            ->brandLogo(asset('images/logo-honicel-transparent.png'))
            ->brandLogoHeight('2.5rem')
            ->colors([
                'primary' => Color::hex('#146be6'),
            ])
            ->plugin(FilamentShieldPlugin::make())
            ->navigationGroups([
                'Master Data',
                'Penjualan',
                'Perencanaan & Produksi',
                'Gudang & Logistik',
                'Pengadaan',
                'Pengaturan',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                OeeGaugeWidget::class,
                MaterialStockLevelWidget::class,
                OpenPoSummaryWidget::class,
                PocustomerStatusSummary::class,
                StockAlertWidget::class,
                FgStockLevelWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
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
