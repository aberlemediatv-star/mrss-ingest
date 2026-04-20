<?php

namespace App\Filament\Resources\CredentialAccounts;

use App\Filament\Concerns\TenantScopedResource;
use App\Filament\Resources\CredentialAccounts\Pages\ManageCredentialAccounts;
use App\Models\CredentialAccount;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CredentialAccountResource extends Resource
{
    use TenantScopedResource;

    protected static ?string $model = CredentialAccount::class;

    protected static ?string $modelLabel = 'API-Konto';

    protected static ?string $pluralModelLabel = 'API-Konten';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'API-Konten';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('API-Konto')
                    ->icon(Heroicon::OutlinedKey)
                    ->description('Du kannst beliebig viele Konten pro Anbieter anlegen (z. B. drei Google-, zwei Vimeo- und mehrere Dropbox-Konten). Im Listen-Header: „OAuth verbinden“ für jedes weitere Konto, oder Credentials manuell eintragen.')
                    ->schema([
                        Select::make('customer_id')
                            ->label('Kunde')
                            ->relationship('customer', 'name')
                            ->visible(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->required(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->live()
                            ->native(false),
                        TextInput::make('name')
                            ->label('Bezeichnung')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Wird bei OAuth oft automatisch aus E-Mail / Kontoname gesetzt – anpassbar.'),
                        Select::make('provider')
                            ->label('Typ')
                            ->options(CredentialAccount::providerLabels())
                            ->required()
                            ->native(false),
                        KeyValue::make('credentials')
                            ->label('Credentials (verschlüsselt gespeichert)')
                            ->keyLabel('Feld')
                            ->valueLabel('Wert')
                            ->addActionLabel('Feld hinzufügen')
                            ->helperText(
                                'Google OAuth: access_token, refresh_token, expires_at (Unix). Vimeo: access_token. Dropbox: access_token. YouTube: api_key. Google SA: credentials_path (Pfad zur JSON).'
                            )
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('Notizen')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('customer.name')
                    ->label('Kunde')
                    ->visible(fn (): bool => TenantAccess::isPlatformAdmin())
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('provider')
                    ->label('Typ')
                    ->formatStateUsing(fn (string $state): string => CredentialAccount::providerLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        CredentialAccount::PROVIDER_GOOGLE_OAUTH => 'danger',
                        CredentialAccount::PROVIDER_VIMEO_OAUTH => 'info',
                        CredentialAccount::PROVIDER_DROPBOX_OAUTH => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('feed_channels_count')
                    ->counts('feedChannels')
                    ->label('Feeds')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Geändert')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('reconnectGoogle')
                    ->label('Google neu')
                    ->url(fn (CredentialAccount $record): string => route('oauth.google.connect', ['credential_id' => $record->id]))
                    ->visible(fn (CredentialAccount $record): bool => $record->provider === CredentialAccount::PROVIDER_GOOGLE_OAUTH)
                    ->icon(Heroicon::OutlinedArrowPath),
                Action::make('reconnectVimeo')
                    ->label('Vimeo neu')
                    ->url(fn (CredentialAccount $record): string => route('oauth.vimeo.connect', ['credential_id' => $record->id]))
                    ->visible(fn (CredentialAccount $record): bool => $record->provider === CredentialAccount::PROVIDER_VIMEO_OAUTH)
                    ->icon(Heroicon::OutlinedArrowPath),
                Action::make('reconnectDropbox')
                    ->label('Dropbox neu')
                    ->url(fn (CredentialAccount $record): string => route('oauth.dropbox.connect', ['credential_id' => $record->id]))
                    ->visible(fn (CredentialAccount $record): bool => $record->provider === CredentialAccount::PROVIDER_DROPBOX_OAUTH)
                    ->icon(Heroicon::OutlinedArrowPath),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    protected static function withTenantResourceRelations(Builder $query): Builder
    {
        return $query->with('customer');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCredentialAccounts::route('/'),
        ];
    }
}
