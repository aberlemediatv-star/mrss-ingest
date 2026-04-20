<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'Benutzer';

    protected static ?string $pluralModelLabel = 'Benutzer';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Mandanten';

    protected static ?string $navigationLabel = 'Benutzer';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Zugriff')
                    ->icon(Heroicon::OutlinedUsers)
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('E-Mail')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('password')
                            ->label('Passwort')
                            ->password()
                            ->revealable()
                            ->helperText('Beim Anlegen erforderlich. Beim Bearbeiten leer lassen, um das Passwort nicht zu ändern.')
                            ->rule(function () {
                                return function (string $attribute, mixed $value, \Closure $fail): void {
                                    if ($value === null || $value === '') {
                                        return;
                                    }
                                    if (strlen((string) $value) < 8) {
                                        $fail('Mindestens 8 Zeichen.');
                                    }
                                };
                            })
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Select::make('customer_id')
                            ->label('Kunde')
                            ->relationship('customer', 'name')
                            ->visible(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->live()
                            ->native(false)
                            ->helperText('Leer lassen: Plattform-Administrator (sieht alle Kunden und API-Schlüssel).'),
                        Select::make('tenant_role')
                            ->label('Mandanten-Rolle')
                            ->options([
                                'editor' => 'Bearbeiten',
                                'viewer' => 'Nur lesen',
                            ])
                            ->default('editor')
                            ->visible(fn (Get $get): bool => filled($get('customer_id')))
                            ->required(fn (Get $get): bool => filled($get('customer_id')))
                            ->native(false)
                            ->helperText('„Nur lesen“: Panel ansehen, aber keine Feeds/Konten ändern.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-Mail')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('customer.name')
                    ->label('Kunde')
                    ->placeholder('Plattform-Admin')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('role')
                    ->label('Rolle')
                    ->badge()
                    ->getStateUsing(fn (User $record): string => $record->customer_id === null ? 'Plattform' : 'Kunde')
                    ->color(fn (string $state): string => $state === 'Plattform' ? 'danger' : 'info'),
                TextColumn::make('tenant_role')
                    ->label('Mandant')
                    ->badge()
                    ->placeholder('—')
                    ->formatStateUsing(function (?string $state, User $record): ?string {
                        if ($record->customer_id === null) {
                            return null;
                        }

                        return match ($state) {
                            'viewer' => 'Nur lesen',
                            default => 'Bearbeiten',
                        };
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'viewer' => 'warning',
                        default => 'success',
                    })
                    ->toggleable(),
                IconColumn::make('has_email_authentication')
                    ->label('E-Mail-2FA')
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedShieldCheck)
                    ->falseIcon(Heroicon::OutlinedShieldExclamation)
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Geändert')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateFormDataUsing(function (array $data): array {
                        if (($data['customer_id'] ?? null) === null || $data['customer_id'] === '') {
                            $data['tenant_role'] = null;
                        } elseif (($data['tenant_role'] ?? '') === '' || $data['tenant_role'] === null) {
                            $data['tenant_role'] = 'editor';
                        }
                        if (($data['password'] ?? '') === '' || $data['password'] === null) {
                            unset($data['password']);
                        }

                        return $data;
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('customer');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return TenantAccess::isPlatformAdmin();
    }

    public static function canCreate(): bool
    {
        return TenantAccess::isPlatformAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return TenantAccess::isPlatformAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        if (! TenantAccess::isPlatformAdmin()) {
            return false;
        }

        /** @var User $record */
        return $record->id !== auth()->id();
    }
}
