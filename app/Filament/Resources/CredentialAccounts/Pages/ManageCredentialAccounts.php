<?php

namespace App\Filament\Resources\CredentialAccounts\Pages;

use App\Filament\Resources\CredentialAccounts\CredentialAccountResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageCredentialAccounts extends ManageRecords
{
    protected static string $resource = CredentialAccountResource::class;

    public function mount(): void
    {
        if ($msg = session()->pull('oauth_connect_message')) {
            Notification::make()->title($msg)->success()->send();
        }
        if ($msg = session()->pull('oauth_connect_error')) {
            Notification::make()->title($msg)->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('connectGoogle')
                    ->label('Google (Drive / GCS)')
                    ->url(route('oauth.google.connect'))
                    ->icon(Heroicon::OutlinedGlobeAlt),
                Action::make('connectVimeo')
                    ->label('Vimeo')
                    ->url(route('oauth.vimeo.connect'))
                    ->icon(Heroicon::OutlinedPlay),
                Action::make('connectDropbox')
                    ->label('Dropbox')
                    ->url(route('oauth.dropbox.connect'))
                    ->icon(Heroicon::OutlinedCloud),
            ])
                ->label('Weiteres Konto verbinden')
                ->tooltip('Jeder Eintrag legt ein neues API-Konto an – beliebig oft pro Anbieter.')
                ->icon(Heroicon::OutlinedLink)
                ->button()
                ->color('gray'),
            CreateAction::make(),
        ];
    }
}
