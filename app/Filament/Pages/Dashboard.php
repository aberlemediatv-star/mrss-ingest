<?php

namespace App\Filament\Pages;

use App\Support\TenantAccess;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Übersicht';

    protected static ?string $navigationLabel = 'Übersicht';

    protected static ?int $navigationSort = -100;

    public function getSubheading(): string|Htmlable|null
    {
        if (TenantAccess::isPlatformAdmin()) {
            return 'Navigation: Feeds & Ausgabe · Mandanten · Plattform';
        }

        return 'Navigation: Feeds & Ausgabe (Kanal-Listen, Ausgabe-Feeds, API-Konten, FTP)';
    }
}
