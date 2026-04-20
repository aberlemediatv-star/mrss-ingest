<?php

namespace App\Filament\Resources\YoutubeExportSchedules;

use App\Filament\Resources\YoutubeExportSchedules\Pages\EditYoutubeExportSchedule;
use App\Filament\Resources\YoutubeExportSchedules\Pages\ManageYoutubeExportSchedules;
use App\Models\YoutubeExportSchedule;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class YoutubeExportScheduleResource extends Resource
{
    protected static ?string $model = YoutubeExportSchedule::class;

    protected static ?string $modelLabel = 'Export-Plan';

    protected static ?string $pluralModelLabel = 'Geplante YouTube-Exporte';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'Export-Pläne';

    protected static ?int $navigationSort = 19;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Export-Plan')
                    ->icon(Heroicon::OutlinedClock)
                    ->columns(2)
                    ->schema([
                        TextInput::make('label')
                            ->label('Bezeichnung')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('recipient_email')
                            ->label('Empfänger-E-Mail')
                            ->email()
                            ->required(),
                        Select::make('frequency')
                            ->label('Intervall')
                            ->options([
                                'daily' => 'Täglich',
                                'weekly' => 'Wöchentlich',
                            ])
                            ->required()
                            ->native(false),
                        TextInput::make('hour_utc')
                            ->label('Stunde (UTC)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(23)
                            ->required(),
                        Toggle::make('enabled')
                            ->label('Aktiv')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->label('Bezeichnung')
                    ->searchable(),
                TextColumn::make('recipient_email')
                    ->label('E-Mail'),
                TextColumn::make('frequency')
                    ->label('Intervall')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'daily' => 'Täglich',
                        'weekly' => 'Wöchentlich',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'daily' => 'info',
                        'weekly' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('next_run_at')
                    ->label('Nächster Lauf (UTC)')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_run_at')
                    ->label('Letzter Lauf')
                    ->dateTime()
                    ->toggleable(),
                IconColumn::make('enabled')
                    ->label('Aktiv')
                    ->boolean(),
            ])
            ->defaultSort('next_run_at')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();
        if (! TenantAccess::isPlatformAdmin()) {
            $q->where('user_id', auth()->id());
        }

        return $q;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageYoutubeExportSchedules::route('/'),
            'edit' => EditYoutubeExportSchedule::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        if (! TenantAccess::isPlatformAdmin() && (int) $record->user_id !== (int) auth()->id()) {
            return false;
        }

        return parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }
}
