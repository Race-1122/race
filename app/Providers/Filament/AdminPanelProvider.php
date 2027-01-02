<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnsureWatchPanelReadOnly;
use App\Support\PlatformPermissions;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Support\AdminAsset;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Blade;
use App\Filament\Pages\AdminDashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        Table::configureUsing(static function (Table $table): void {
            $table->poll(null);
        });

        FilamentView::registerRenderHook(
            'panels::head.end',
            fn (): string => Blade::render('<link rel="stylesheet" href="'.e(AdminAsset::vipCss()).'" />'),
        );
    }

    public function panel(Panel $panel): Panel
    {
        $path = PlatformPermissions::panelPath();

        return $panel
            ->default()
            ->id('race')
            ->path($path === '' ? 'xyz' : $path)
            ->login()
            ->brandName('RACE Admin')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                AdminDashboard::class,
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
                EnsureWatchPanelReadOnly::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}