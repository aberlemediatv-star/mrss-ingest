<?php

namespace App\Filament\Pages;

use App\Models\ApiSettings;
use App\Support\TenantAccess;
use App\Support\TmdbLocaleOptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Throwable;

/**
 * @property-read Schema $form
 */
class ManageApiKeys extends Page
{
    protected string $view = 'filament-panels::pages.page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    protected static bool $shouldRegisterNavigation = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|\UnitEnum|null $navigationGroup = 'Plattform';

    protected static ?string $navigationLabel = 'API-Schlüssel';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return TenantAccess::isPlatformAdmin();
    }

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'api-keys';
    }

    public function getTitle(): string|Htmlable
    {
        return 'API-Schlüssel';
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'API-Schlüssel & Zugangsdaten';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Hinterlege hier alle Keys für Feeds, TMDB, Google, Vimeo und Dropbox. Leere Felder nutzen weiterhin die Werte aus der .env. Gespeicherte Werte überschreiben die Umgebung zur Laufzeit und liegen verschlüsselt in der Datenbank.';
    }

    public function mount(): void
    {
        $defaults = ApiSettings::defaultsFromConfig();
        $stored = ApiSettings::singleton()->payload ?? [];
        $this->form->fill(array_merge($defaults, is_array($stored) ? $stored : []));
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        $secret = fn (TextInput $i) => $i->password()->revealable(filament()->arePasswordsRevealable());

        return $schema
            ->components([
                Section::make('MRSS & TMDB')
                    ->description('YouTube Data API. TMDB: Schlüssel unter themoviedb.org/settings/api — Standard-Sprache für alle Feeds ohne eigene TMDB-Sprache.')
                    ->schema([
                        TextInput::make('youtube_api_key')
                            ->label('YouTube API Key')
                            ->maxLength(500),
                        $secret(
                            TextInput::make('tmdb_api_key')
                                ->label('TMDB API Key')
                                ->maxLength(500)
                        ),
                        Select::make('tmdb_language')
                            ->label('TMDB Standard-Sprache')
                            ->options(TmdbLocaleOptions::forFilament())
                            ->default('')
                            ->native(false)
                            ->helperText('Pro Feed kann unter „Ausgabe-Feeds“ eine andere Sprache gesetzt werden.'),
                    ])
                    ->columns(2),
                Section::make('Google (Service Account & OAuth-Apps)')
                    ->description('Pfad zur Service-Account-JSON, optionale OAuth-Client-Daten für Login und API-Konten.')
                    ->schema([
                        TextInput::make('google_application_credentials')
                            ->label('Service Account JSON (Pfad)')
                            ->maxLength(2000),
                        $secret(
                            TextInput::make('google_drive_access_token')
                                ->label('Google Drive Access Token (optional, Legacy)')
                                ->maxLength(4000)
                        ),
                        TextInput::make('google_client_id')
                            ->label('Google Client ID')
                            ->maxLength(500),
                        $secret(
                            TextInput::make('google_client_secret')
                                ->label('Google Client Secret')
                                ->maxLength(500)
                        ),
                        TextInput::make('google_login_redirect_uri')
                            ->label('Redirect: Admin-Login')
                            ->url()
                            ->maxLength(2000),
                        TextInput::make('google_api_redirect_uri')
                            ->label('Redirect: API OAuth (Drive/GCS)')
                            ->url()
                            ->maxLength(2000),
                        TextInput::make('google_allowed_domain')
                            ->label('Erlaubte Google-Mail-Domain (optional)')
                            ->maxLength(255),
                    ])
                    ->columns(2),
                Section::make('Vimeo')
                    ->schema([
                        TextInput::make('vimeo_client_id')
                            ->label('Vimeo Client ID')
                            ->maxLength(500),
                        $secret(
                            TextInput::make('vimeo_client_secret')
                                ->label('Vimeo Client Secret')
                                ->maxLength(500)
                        ),
                        TextInput::make('vimeo_redirect_uri')
                            ->label('Vimeo Redirect URI')
                            ->url()
                            ->maxLength(2000),
                        $secret(
                            TextInput::make('vimeo_access_token')
                                ->label('Vimeo Access Token (optional, ohne OAuth-Flow)')
                                ->maxLength(4000)
                        ),
                    ])
                    ->columns(2),
                Section::make('Dropbox')
                    ->schema([
                        TextInput::make('dropbox_oauth_client_id')
                            ->label('Dropbox OAuth App Key')
                            ->maxLength(500),
                        $secret(
                            TextInput::make('dropbox_oauth_client_secret')
                                ->label('Dropbox OAuth App Secret')
                                ->maxLength(500)
                        ),
                        TextInput::make('dropbox_oauth_redirect_uri')
                            ->label('Dropbox Redirect URI')
                            ->url()
                            ->maxLength(2000),
                        $secret(
                            TextInput::make('dropbox_access_token')
                                ->label('Dropbox Access Token (optional, Legacy)')
                                ->maxLength(4000)
                        ),
                    ])
                    ->columns(2),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
            ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())
                    ->alignment(Alignment::Start)
                    ->fullWidth(false)
                    ->key('form-actions'),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Speichern')
                ->submit('save')
                ->keyBindings(['mod+s']),
        ];
    }

    public function save(): void
    {
        try {
            $data = $this->form->getState();
            $base = array_fill_keys(array_keys(ApiSettings::configKeyMap()), '');
            $merged = array_merge($base, is_array($data) ? $data : []);
            $settings = ApiSettings::singleton();
            $settings->payload = $merged;
            $settings->save();
            ApiSettings::applyToConfig();
            Notification::make()
                ->title('API-Einstellungen gespeichert.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title('Speichern fehlgeschlagen: '.$e->getMessage())
                ->danger()
                ->send();
        }
    }
}
