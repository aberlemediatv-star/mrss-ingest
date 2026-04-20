<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnforceAdminIpAllowlist;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Storage;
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
            ->passwordReset()
            ->multiFactorAuthentication([
                EmailAuthentication::make()
                    ->codeExpiryMinutes(10),
            ])
            ->profile()
            ->brandName('MRSS Ingest')
            ->brandLogo(fn (): ?string => self::brandLogoUrl())
            ->sidebarCollapsibleOnDesktop(false)
            ->maxContentWidth(Width::SevenExtraLarge)
            ->navigationGroups([
                NavigationGroup::make('Feeds & Ausgabe')
                    ->icon(Heroicon::OutlinedRss),
                NavigationGroup::make('Mandanten')
                    ->icon(Heroicon::OutlinedBuildingOffice2),
                NavigationGroup::make('Plattform')
                    ->icon(Heroicon::OutlinedCog6Tooth),
            ])
            ->colors([
                'primary' => Color::hex(self::brandPrimaryHex()),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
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
                EnforceAdminIpAllowlist::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->renderHook(
                PanelsRenderHook::FOOTER,
                fn (): string => view('filament.hooks.imh-footer')->render(),
            );
    }

    private static function brandLogoUrl(): ?string
    {
        $path = auth()->user()?->customer?->brand_logo_path;
        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    private static function brandPrimaryHex(): string
    {
        $hex = auth()->user()?->customer?->brand_primary_color;

        return is_string($hex) && preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) ? $hex : '#f59e0b';
    }
}
