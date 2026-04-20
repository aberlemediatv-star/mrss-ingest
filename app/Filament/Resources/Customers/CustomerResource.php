<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\ManageCustomers;
use App\Models\Customer;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $modelLabel = 'Kunde';

    protected static ?string $pluralModelLabel = 'Kunden & Profile';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Mandanten';

    protected static ?string $navigationLabel = 'Kunden';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Profil')
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('Kurz-Slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255)
                            ->helperText('Interner Kurzname (z. B. partner-xyz).'),
                        Textarea::make('notes')
                            ->label('Notizen')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Branding (Panel)')
                    ->icon(Heroicon::OutlinedPaintBrush)
                    ->description('Logo und Primärfarbe für das Admin-Panel dieses Mandanten.')
                    ->collapsed()
                    ->schema([
                        FileUpload::make('brand_logo_path')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('customers/logos')
                            ->imageEditor()
                            ->maxSize(2048)
                            ->columnSpanFull(),
                        ColorPicker::make('brand_primary_color')
                            ->label('Primärfarbe')
                            ->nullable(),
                    ])
                    ->columns(2),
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
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable(),
                TextColumn::make('users_count')
                    ->label('Benutzer')
                    ->counts('users')
                    ->sortable(),
                TextColumn::make('feed_channels_count')
                    ->label('Feeds')
                    ->counts('feedChannels')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Erstellt')
                    ->dateTime()
                    ->sortable()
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

    public static function getPages(): array
    {
        return [
            'index' => ManageCustomers::route('/'),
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

        /** @var Customer $record */
        return ! $record->users()->exists();
    }
}
