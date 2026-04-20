<?php

namespace App\Filament\Resources\FeedChannels;

use App\Filament\Concerns\TenantScopedResource;
use App\Filament\Resources\FeedChannels\Pages\ManageFeedChannels;
use App\Jobs\DeliverFtpToDestinationJob;
use App\Models\CredentialAccount;
use App\Models\FeedChannel;
use App\Models\FeedChannelGroup;
use App\Models\FtpDestination;
use App\Support\TenantAccess;
use App\Support\TmdbLocaleOptions;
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
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FeedChannelResource extends Resource
{
    use TenantScopedResource;

    protected static ?string $model = FeedChannel::class;

    protected static ?string $modelLabel = 'Ausgabe-Feed';

    protected static ?string $pluralModelLabel = 'Ausgabe-Feeds';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRss;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'Ausgabe-Feeds';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Zuordnung & Status')
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->columns(2)
                    ->schema([
                        Select::make('customer_id')
                            ->label('Kunde')
                            ->relationship('customer', 'name')
                            ->visible(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->required(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->live()
                            ->native(false),
                        Select::make('feed_channel_group_id')
                            ->label('Kanal-Liste (FAST / Partner)')
                            ->options(function (Get $get): array {
                                $cid = auth()->user()?->customer_id ?? $get('customer_id');
                                if ($cid === null || $cid === '') {
                                    return [];
                                }

                                return FeedChannelGroup::query()
                                    ->where('customer_id', $cid)
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Select::make('credential_account_id')
                            ->label('API-Konto (OAuth / Keys)')
                            ->options(function (Get $get): array {
                                $cid = auth()->user()?->customer_id ?? $get('customer_id');
                                if ($cid === null || $cid === '') {
                                    return [];
                                }

                                return CredentialAccount::query()
                                    ->where('customer_id', $cid)
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->helperText('Optional: mehrere Konten statt nur .env. Passt zum Quell-Typ (Google, Vimeo, Dropbox, YouTube-Key).'),
                        TextInput::make('name')
                            ->label('Anzeigename')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('URL-Slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255)
                            ->helperText(fn (): string => 'Öffentliche URL: '.url('/feed/{slug}')),
                        Toggle::make('is_active')
                            ->label('Aktiv')
                            ->default(true),
                        Toggle::make('schedule_enabled')
                            ->label('Geplante Aktualisierung')
                            ->helperText('Dispatch per Cron (`schedule:run`) und Queue-Worker. Aktualisiert Metriken und den Feed-Cache.')
                            ->default(false),
                    ]),
                Section::make('Quelle')
                    ->icon(Heroicon::OutlinedCloud)
                    ->schema([
                        Select::make('source_type')
                            ->label('Quelle')
                            ->options([
                                'youtube' => 'YouTube',
                                'drive' => 'Google Drive',
                                'gcs' => 'Google Cloud Storage',
                                's3' => 'S3-kompatibel (AWS, R2, MinIO, Wasabi, …)',
                                'dropbox' => 'Dropbox',
                                'vimeo' => 'Vimeo',
                            ])
                            ->required()
                            ->native(false),
                        KeyValue::make('source_params')
                            ->label('Parameter (Key/Value)')
                            ->keyLabel('Schlüssel')
                            ->valueLabel('Wert')
                            ->addActionLabel('Zeile hinzufügen')
                            ->helperText('YouTube: channel_id / handle. Drive: folder_id. GCS: bucket, prefix. S3: bucket, prefix, region, optional endpoint (R2/MinIO). Dropbox: path. Vimeo: vimeo_user (me), album_id. FTP-Lieferung nutzt dieselben Feeds (direkte Medien-URLs).')
                            ->columnSpanFull(),
                    ]),
                Section::make('TMDB (Filmdatenbank)')
                    ->icon(Heroicon::OutlinedFilm)
                    ->collapsed()
                    ->description('Anreicherung mit themoviedb.org: Handlung, Bewertung, Genres, Cast — ohne API-Key unter „API-Schlüssel“ bleibt sie aus.')
                    ->schema([
                        Toggle::make('tmdb_enabled')
                            ->label('TMDB aktivieren')
                            ->default(true)
                            ->live(),
                        Select::make('tmdb_language')
                            ->label('Sprache für Texte & Suche')
                            ->options(TmdbLocaleOptions::forFilament())
                            ->default('')
                            ->native(false),
                        Select::make('tmdb_match')
                            ->label('Treffer-Auswahl')
                            ->options([
                                'popularity' => 'Bester Treffer (Popularität, ggf. Jahr aus Titel)',
                                'first' => 'Erstes TMDB-Ergebnis (schnell, weniger genau)',
                            ])
                            ->default('popularity')
                            ->native(false)
                            ->visible(fn ($get) => $get('tmdb_enabled')),
                        Toggle::make('tmdb_poster_thumbnail')
                            ->label('TMDB-Poster als Vorschaubild')
                            ->helperText('Wenn die Quelle kein Thumbnail liefert, wird das Film-/Serien-Poster von TMDB genutzt (u. a. für MRSS & Podcast).')
                            ->default(true)
                            ->visible(fn ($get) => $get('tmdb_enabled')),
                    ])
                    ->columns(2),
                Section::make('Ausgabe')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->schema([
                        Select::make('format')
                            ->label('Feed-Format')
                            ->options([
                                'mrss' => 'MRSS (Media RSS)',
                                'rss2' => 'RSS 2.0',
                                'atom' => 'Atom',
                                'jsonfeed' => 'JSON Feed',
                                'podcast' => 'Podcast RSS (iTunes)',
                                'opml' => 'OPML',
                            ])
                            ->default('mrss')
                            ->required()
                            ->native(false),
                        TextInput::make('max_items')
                            ->label('Max. Einträge')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(500)
                            ->default(25),
                        TextInput::make('title_override')
                            ->label('Titel (optional)')
                            ->maxLength(255),
                        Textarea::make('description_override')
                            ->label('Beschreibung (optional)')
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
                TextColumn::make('group.name')
                    ->label('Liste')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable(),
                TextColumn::make('feed_url')
                    ->label('Feed-URL')
                    ->getStateUsing(fn (FeedChannel $record): string => url('/feed/'.$record->slug))
                    ->copyable()
                    ->copyMessage('Kopiert'),
                TextColumn::make('source_type')
                    ->label('Quelle')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'youtube' => 'danger',
                        'vimeo' => 'info',
                        'drive' => 'warning',
                        'gcs', 's3' => 'gray',
                        'dropbox' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('format')
                    ->label('Format')
                    ->badge()
                    ->color('gray'),
                IconColumn::make('is_active')
                    ->label('Aktiv')
                    ->boolean(),
                IconColumn::make('tmdb_enabled')
                    ->label('TMDB')
                    ->boolean(),
                IconColumn::make('schedule_enabled')
                    ->label('Zeitplan')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('last_refresh_at')
                    ->label('Letzter Refresh')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_refresh_duration_ms')
                    ->label('ms')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_tmdb_requests')
                    ->label('TMDB-Req.')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_refresh_error')
                    ->label('Refresh-Fehler')
                    ->limit(40)
                    ->tooltip(fn (FeedChannel $record): ?string => $record->last_refresh_error)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_ftp_at')
                    ->label('Letztes FTP')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_ftp_bytes_uploaded')
                    ->label('FTP Bytes')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Geändert')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('deliverFtp')
                    ->label('FTP-Lieferung')
                    ->icon(Heroicon::OutlinedCloudArrowUp)
                    ->visible(fn (): bool => TenantAccess::tenantCanEdit())
                    ->modalHeading('Inhalt zum Partner-FTP hochladen')
                    ->modalDescription('Gilt für jede Quelle (YouTube, Google Drive, GCS, S3/R2/MinIO, Dropbox, Vimeo): feed.mrss, manifest.json, je Eintrag JSON, Vorschaubilder per HTTP. Bei direkter Medien-URL (z. B. Vimeo-Download, Cloud-Direktlinks) wird die Datei optional mitgeladen — YouTube nur als Link im Feed, kein Video-Download. Partner Waipu / Rakuten / Joyn: zusätzlich waipu_feed.mrss, rakuten_feed.mrss bzw. joyn_feed.mrss (gleicher Inhalt wie feed.mrss).')
                    ->form([
                        Select::make('ftp_destination_id')
                            ->label('FTP-Ziel')
                            ->options(function (FeedChannel $record): array {
                                $cid = TenantAccess::customerIdForQuery() ?? $record->customer_id;
                                $q = FtpDestination::query()->where('is_active', true);
                                if ($cid !== null) {
                                    $q->where('customer_id', $cid);
                                }

                                return $q->orderBy('name')->pluck('name', 'id')->all();
                            })
                            ->required()
                            ->searchable(),
                    ])
                    ->action(function (array $data, FeedChannel $record): void {
                        $dest = FtpDestination::query()->findOrFail($data['ftp_destination_id']);
                        $userCid = auth()->user()?->customer_id;
                        if ($userCid !== null && (int) $dest->customer_id !== (int) $userCid) {
                            Notification::make()
                                ->title('Zugriff verweigert')
                                ->body('Dieses FTP-Ziel gehört nicht zu Ihrem Mandanten.')
                                ->danger()
                                ->send();

                            return;
                        }
                        DeliverFtpToDestinationJob::dispatch($record->id, $dest->id);
                        Notification::make()
                            ->title('FTP-Lieferung gestartet')
                            ->body('Die Verarbeitung läuft in der Warteschlange (Queue). Bei Fehlern erhalten Sie ggf. eine E-Mail/Webhook.')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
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
        return $query->with(['group', 'customer']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFeedChannels::route('/'),
        ];
    }
}
