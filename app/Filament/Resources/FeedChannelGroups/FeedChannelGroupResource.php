<?php

namespace App\Filament\Resources\FeedChannelGroups;

use App\Filament\Concerns\TenantScopedResource;
use App\Filament\Resources\FeedChannelGroups\Pages\ManageFeedChannelGroups;
use App\Models\FeedChannelGroup;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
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

class FeedChannelGroupResource extends Resource
{
    use TenantScopedResource;

    protected static ?string $model = FeedChannelGroup::class;

    protected static ?string $modelLabel = 'Kanal-Liste';

    protected static ?string $pluralModelLabel = 'Kanal-Listen';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'Kanal-Listen';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Kanal-Liste')
                    ->icon(Heroicon::OutlinedFolder)
                    ->schema([
                        Select::make('customer_id')
                            ->label('Kunde')
                            ->relationship('customer', 'name')
                            ->visible(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->required(fn (): bool => TenantAccess::isPlatformAdmin())
                            ->live()
                            ->native(false),
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Interner Kurzname (z. B. partner-xyz). Pro Kunde eindeutig (wird beim Speichern geprüft).'),
                        Textarea::make('notes')
                            ->label('Notizen')
                            ->rows(3)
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
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable(),
                TextColumn::make('feed_channels_count')
                    ->label('Feeds')
                    ->counts('feedChannels')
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
            'index' => ManageFeedChannelGroups::route('/'),
        ];
    }
}
