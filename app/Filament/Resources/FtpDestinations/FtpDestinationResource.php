<?php

namespace App\Filament\Resources\FtpDestinations;

use App\Filament\Concerns\TenantScopedResource;
use App\Filament\Resources\FtpDestinations\Pages\ManageFtpDestinations;
use App\Models\FtpDestination;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FtpDestinationResource extends Resource
{
    use TenantScopedResource;

    protected static function passwordRequired(Get $get): bool
    {
        $d = (string) $get('driver');

        if (in_array($d, FtpDestination::ftpFamilyDrivers(), true)) {
            return true;
        }

        if ($d === FtpDestination::DRIVER_SFTP_KEY) {
            return false;
        }

        if ($d === FtpDestination::DRIVER_SFTP) {
            return ! (bool) $get('use_ssh_agent');
        }

        return true;
    }

    protected static ?string $model = FtpDestination::class;

    protected static ?string $modelLabel = 'FTP-Ziel';

    protected static ?string $pluralModelLabel = 'FTP-Ziele (Partner)';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServer;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'FTP-Ziele';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Allgemein')
                    ->icon(Heroicon::OutlinedServer)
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
                            ->maxLength(255),
                        Select::make('partner')
                            ->label('Partner-Typ')
                            ->options(FtpDestination::partnerLabels())
                            ->default(FtpDestination::PARTNER_GENERIC)
                            ->required()
                            ->native(false)
                            ->helperText('Waipu / Rakuten / Joyn: zusätzliche MRSS-Kopien.'),
                        Toggle::make('is_active')
                            ->label('Aktiv')
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make('Verbindung')
                    ->icon(Heroicon::OutlinedLink)
                    ->description('Protokoll, Host und Zugangsdaten für die FTP/SFTP-Verbindung.')
                    ->schema([
                        Select::make('driver')
                            ->label('Protokoll')
                            ->options(FtpDestination::driverLabels())
                            ->default(FtpDestination::DRIVER_SFTP)
                            ->required()
                            ->native(false)
                            ->live(),
                        TextInput::make('host')
                            ->label('Host')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('port')
                            ->label('Port')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(65535)
                            ->placeholder(fn (Get $get): string => match ((string) $get('driver')) {
                                FtpDestination::DRIVER_FTPS_IMPLICIT => '990',
                                FtpDestination::DRIVER_SFTP, FtpDestination::DRIVER_SFTP_KEY => '22',
                                default => '21',
                            }),
                        TextInput::make('username')
                            ->label('Benutzername')
                            ->required()
                            ->maxLength(255)
                            ->autocomplete(false),
                        TextInput::make('password')
                            ->label('Passwort')
                            ->password()
                            ->revealable()
                            ->required(fn (Get $get): bool => static::passwordRequired($get))
                            ->maxLength(500)
                            ->helperText('Bei SFTP mit ssh-agent oder reinem SSH-Key leer lassen.'),
                        TextInput::make('root_path')
                            ->label('Remote-Stammordner')
                            ->placeholder('/incoming oder leer')
                            ->maxLength(500)
                            ->helperText('Pro Feed wird ein Unterordner mit dem Slug angelegt.'),
                    ])
                    ->columns(2),
                Section::make('SSH-Optionen')
                    ->icon(Heroicon::OutlinedKey)
                    ->visible(fn (Get $get): bool => in_array($get('driver'), FtpDestination::sftpFamilyDrivers(), true))
                    ->collapsed()
                    ->schema([
                        Textarea::make('private_key')
                            ->label('SSH-Privatkey (PEM)')
                            ->rows(6)
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => $get('driver') === FtpDestination::DRIVER_SFTP_KEY)
                            ->required(fn (Get $get): bool => $get('driver') === FtpDestination::DRIVER_SFTP_KEY)
                            ->helperText('Wird verschlüsselt gespeichert.'),
                        TextInput::make('passphrase')
                            ->label('Key-Passphrase')
                            ->password()
                            ->revealable()
                            ->maxLength(500)
                            ->visible(fn (Get $get): bool => $get('driver') === FtpDestination::DRIVER_SFTP_KEY),
                        TextInput::make('host_fingerprint')
                            ->label('Host-Key-Fingerprint (optional)')
                            ->maxLength(512),
                        Toggle::make('use_ssh_agent')
                            ->label('SSH-Agent verwenden')
                            ->default(false)
                            ->helperText('Passwort dann nicht nötig.'),
                    ])
                    ->columns(2),
                Section::make('FTP-Optionen')
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->visible(fn (Get $get): bool => in_array($get('driver'), FtpDestination::ftpFamilyDrivers(), true))
                    ->collapsed()
                    ->schema([
                        Toggle::make('passive')
                            ->label('Passiv-Modus (PASV)')
                            ->default(true),
                        Toggle::make('ftp_utf8')
                            ->label('UTF-8 (OPTS UTF8)')
                            ->default(false),
                        Toggle::make('ignore_passive_address')
                            ->label('Passive-IP ignorieren')
                            ->default(false)
                            ->helperText('Hinter NAT/Firewall, wenn der Server eine private IP meldet.'),
                    ])
                    ->columns(2),
                Section::make('Erweitert')
                    ->collapsed()
                    ->schema([
                        TextInput::make('timeout')
                            ->label('Timeout (Sekunden)')
                            ->numeric()
                            ->default(90)
                            ->minValue(10)
                            ->maxValue(600),
                        Textarea::make('notes')
                            ->label('Notizen')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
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
                TextColumn::make('partner')
                    ->label('Partner')
                    ->formatStateUsing(fn (?string $state): string => FtpDestination::partnerLabels()[$state] ?? (string) $state)
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        FtpDestination::PARTNER_GENERIC => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('driver')
                    ->label('Typ')
                    ->formatStateUsing(fn (?string $state): string => FtpDestination::driverLabels()[$state] ?? (string) $state)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('host')
                    ->label('Host')
                    ->searchable(),
                TextColumn::make('root_path')
                    ->label('Pfad')
                    ->limit(30),
                IconColumn::make('is_active')
                    ->label('Aktiv')
                    ->boolean(),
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
            'index' => ManageFtpDestinations::route('/'),
        ];
    }
}
