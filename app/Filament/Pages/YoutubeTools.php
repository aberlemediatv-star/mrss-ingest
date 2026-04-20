<?php

namespace App\Filament\Pages;

use App\Models\FeedChannel;
use App\Models\YoutubeExportSchedule;
use App\Models\YoutubeMetricSnapshot;
use App\Services\YoutubeChannelExportService;
use App\Services\YoutubeExportFormStateMapper;
use App\Support\TenantAccess;
use App\Support\YoutubeExportColumnDefinitions;
use App\Support\YoutubeTabularExport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * @property-read Schema $form
 */
class YoutubeTools extends Page
{
    protected string $view = 'filament.pages.youtube-tools';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $tableRows = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $displayRows = [];

    /**
     * @var list<string>
     */
    public array $visibleColumns = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $diffRows = [];

    protected static bool $shouldRegisterNavigation = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'YouTube-Tools';

    protected static ?int $navigationSort = 18;

    public static function canAccess(): bool
    {
        return true;
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return 'youtube-tools';
    }

    public function getTitle(): string|Htmlable
    {
        return 'YouTube-Tools';
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Kanal-Inhalt: Liste, Export & Metriken';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'YouTube Data API v3 (Kontingente beachten). Kurz-Cache (ca. 120 s) für identische Abfragen.';
    }

    public function mount(): void
    {
        $defaults = array_keys(YoutubeExportColumnDefinitions::LABELS);
        $this->form->fill([
            'list_source' => 'uploads',
            'mode' => 'from_feed',
            'max_videos' => 50,
            'export_format' => 'csv',
            'csv_delimiter' => 'semicolon',
            'sort_preview' => 'published_at_desc',
            'filter_min_views' => null,
            'export_columns' => array_values(array_intersect(
                ['video_id', 'title', 'published_at', 'duration_seconds', 'view_count', 'like_count', 'url'],
                $defaults,
            )),
            'schedule_frequency' => 'weekly',
            'schedule_hour_utc' => 6,
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        $labels = YoutubeExportColumnDefinitions::LABELS;

        return $schema
            ->components([
                Section::make('1 · Quelle')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->description('Kanal oder Playlist auswählen. Jede Abfrage verbraucht API-Units — identische Parameter werden ca. 120 s gecacht.')
                    ->schema([
                        Radio::make('list_source')
                            ->label('Liste')
                            ->options([
                                'uploads' => 'Kanal-Uploads (Standard)',
                                'playlist' => 'Beliebige Playlist (ID oder URL mit list=…)',
                            ])
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('playlist_input')
                            ->label('Playlist-ID oder YouTube-URL')
                            ->maxLength(2000)
                            ->visible(fn ($get) => ($get('list_source') ?? 'uploads') === 'playlist')
                            ->columnSpanFull(),
                        Radio::make('mode')
                            ->label('Uploads-Quelle')
                            ->options([
                                'from_feed' => 'Aus bestehendem Ausgabe-Feed (YouTube)',
                                'manual' => 'Manuell (Kanal-ID / Handle / Benutzername)',
                            ])
                            ->live()
                            ->visible(fn ($get) => ($get('list_source') ?? 'uploads') === 'uploads')
                            ->columnSpanFull(),
                        Select::make('feed_channel_id')
                            ->label('Ausgabe-Feed')
                            ->options(fn (): array => $this->youtubeFeedOptions())
                            ->searchable()
                            ->preload()
                            ->visible(fn ($get) => ($get('list_source') ?? 'uploads') === 'uploads' && ($get('mode') ?? 'manual') === 'from_feed')
                            ->required(fn ($get) => ($get('list_source') ?? 'uploads') === 'uploads' && ($get('mode') ?? 'manual') === 'from_feed'),
                        TextInput::make('channel_id')
                            ->label('Kanal-ID (UC…)')
                            ->maxLength(128)
                            ->visible(fn ($get) => ($get('list_source') ?? 'uploads') === 'uploads' && ($get('mode') ?? 'manual') === 'manual'),
                        TextInput::make('handle')
                            ->label('Handle (@…)')
                            ->maxLength(128)
                            ->placeholder('@channelname')
                            ->visible(fn ($get) => ($get('list_source') ?? 'uploads') === 'uploads' && ($get('mode') ?? 'manual') === 'manual'),
                        TextInput::make('username')
                            ->label('Legacy-Benutzername')
                            ->maxLength(128)
                            ->visible(fn ($get) => ($get('list_source') ?? 'uploads') === 'uploads' && ($get('mode') ?? 'manual') === 'manual'),
                        TextInput::make('max_videos')
                            ->label('Max. Videos')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(500)
                            ->default(50)
                            ->required(),
                    ])
                    ->columns(2),
                Section::make('2 · Spalten & Export')
                    ->icon(Heroicon::OutlinedTableCells)
                    ->description('Felder für Tabelle und Datei. Format und Trennzeichen für den Download.')
                    ->schema([
                        CheckboxList::make('export_columns')
                            ->label('Felder')
                            ->options($labels)
                            ->columns(3)
                            ->bulkToggleable()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('export_format')
                            ->label('Format')
                            ->options([
                                'csv' => 'CSV',
                                'xlsx' => 'Excel (XLSX)',
                            ])
                            ->native(false),
                        Select::make('csv_delimiter')
                            ->label('CSV-Trennzeichen')
                            ->options([
                                'semicolon' => 'Semikolon (;)',
                                'comma' => 'Komma (,)',
                            ])
                            ->visible(fn ($get) => ($get('export_format') ?? 'csv') === 'csv')
                            ->native(false),
                    ])
                    ->columns(2),
                Section::make('3 · Sortierung & Filter')
                    ->icon(Heroicon::OutlinedFunnel)
                    ->description('Reihenfolge und Mindest-Aufrufe für die Vorschau-Tabelle.')
                    ->schema([
                        Select::make('sort_preview')
                            ->label('Sortierung')
                            ->options([
                                'published_at_desc' => 'Datum · neueste zuerst',
                                'published_at_asc' => 'Datum · älteste zuerst',
                                'view_count_desc' => 'Aufrufe · höchste zuerst',
                                'view_count_asc' => 'Aufrufe · niedrigste zuerst',
                                'title_asc' => 'Titel A–Z',
                            ])
                            ->live()
                            ->afterStateUpdated(fn () => $this->refreshDisplayRows())
                            ->native(false),
                        TextInput::make('filter_min_views')
                            ->label('Min. Aufrufe (optional)')
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn () => $this->refreshDisplayRows()),
                    ])
                    ->columns(2)
                    ->collapsed(),
                Section::make('4 · Snapshots & Vergleich')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->description('Aktuelle Daten als Snapshot sichern und zwei Zeitpunkte vergleichen (Aufrufzahlen-Diff).')
                    ->schema([
                        TextInput::make('snapshot_label')
                            ->label('Name für Snapshot')
                            ->maxLength(120)
                            ->placeholder('z. B. KW14 Baseline'),
                        Select::make('compare_snapshot_a')
                            ->label('Snapshot A')
                            ->options(fn (): array => $this->snapshotOptions())
                            ->native(false),
                        Select::make('compare_snapshot_b')
                            ->label('Snapshot B')
                            ->options(fn (): array => $this->snapshotOptions())
                            ->native(false),
                    ])
                    ->columns(2)
                    ->collapsed(),
                Section::make('5 · Geplanter E-Mail-Export')
                    ->icon(Heroicon::OutlinedClock)
                    ->description('CSV/XLSX automatisch per Mail. Erfordert Cron (schedule:run) + Queue-Worker.')
                    ->schema([
                        TextInput::make('schedule_label')
                            ->label('Bezeichnung')
                            ->maxLength(120),
                        TextInput::make('schedule_email')
                            ->label('Empfänger-E-Mail')
                            ->email()
                            ->maxLength(255),
                        Select::make('schedule_frequency')
                            ->label('Intervall')
                            ->options([
                                'daily' => 'Täglich',
                                'weekly' => 'Wöchentlich',
                            ])
                            ->native(false),
                        TextInput::make('schedule_hour_utc')
                            ->label('Stunde (UTC)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(23)
                            ->default(6),
                    ])
                    ->columns(2)
                    ->collapsed(),
            ]);
    }

    /**
     * @return array<int|string, string>
     */
    private function youtubeFeedOptions(): array
    {
        $q = FeedChannel::query()
            ->where('source_type', 'youtube')
            ->orderBy('name');

        if ($cid = TenantAccess::customerIdForQuery()) {
            $q->where('customer_id', $cid);
        }

        return $q->pluck('name', 'id')->all();
    }

    /**
     * @return array<int|string, string>
     */
    private function snapshotOptions(): array
    {
        $q = YoutubeMetricSnapshot::query()
            ->where('user_id', auth()->id())
            ->orderByDesc('created_at')
            ->limit(50);

        return $q->get()->mapWithKeys(fn (YoutubeMetricSnapshot $s): array => [
            $s->id => $s->label.' · '.$s->created_at?->format('Y-m-d H:i'),
        ])->all();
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
            ->id('youtube-tools-form')
            ->footer([
                Actions::make([
                    Action::make('loadList')
                        ->label('Inhalt laden')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->action('loadList'),
                    Action::make('exportFile')
                        ->label('Datei exportieren')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->color('gray')
                        ->action('exportFile'),
                    Action::make('saveSnapshot')
                        ->label('Snapshot speichern')
                        ->icon(Heroicon::OutlinedBookmark)
                        ->color('gray')
                        ->action('saveSnapshot'),
                    Action::make('compareSnapshots')
                        ->label('Snapshots vergleichen')
                        ->icon(Heroicon::OutlinedArrowsRightLeft)
                        ->color('gray')
                        ->action('compareSnapshots'),
                    Action::make('createSchedule')
                        ->label('E-Mail-Plan anlegen')
                        ->icon(Heroicon::OutlinedClock)
                        ->color('gray')
                        ->action('createSchedule'),
                ])
                    ->alignment(Alignment::Start)
                    ->fullWidth(false)
                    ->key('youtube-tools-actions'),
            ]);
    }

    public function loadList(): void
    {
        $state = $this->form->getState();
        $columns = $state['export_columns'] ?? [];
        if (! is_array($columns) || $columns === []) {
            Notification::make()
                ->title('Bitte mindestens eine Spalte wählen.')
                ->warning()
                ->send();

            return;
        }

        try {
            $params = app(YoutubeExportFormStateMapper::class)->toApiParams($state);
            $max = (int) ($state['max_videos'] ?? 50);
            $this->tableRows = app(YoutubeChannelExportService::class)->fetchVideos($params, $max);
            $this->visibleColumns = array_values(array_filter(
                $columns,
                fn (string $c): bool => array_key_exists($c, YoutubeExportColumnDefinitions::LABELS),
            ));
            if ($this->visibleColumns === []) {
                $this->visibleColumns = array_keys(YoutubeExportColumnDefinitions::LABELS);
            }
            $this->refreshDisplayRows();
            $this->diffRows = [];
            Notification::make()
                ->title(count($this->tableRows).' Video(s) geladen.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            $this->tableRows = [];
            $this->displayRows = [];
            Notification::make()
                ->title('Laden fehlgeschlagen')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function refreshDisplayRows(): void
    {
        $state = $this->data ?? [];
        $rows = $this->tableRows;
        $min = isset($state['filter_min_views']) && $state['filter_min_views'] !== '' && $state['filter_min_views'] !== null
            ? (int) $state['filter_min_views']
            : 0;
        if ($min > 0) {
            $rows = array_values(array_filter(
                $rows,
                fn (array $r): bool => (int) ($r['view_count'] ?? 0) >= $min,
            ));
        }
        $sort = (string) ($state['sort_preview'] ?? 'published_at_desc');
        usort($rows, function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'published_at_asc' => $this->cmpPublished($a, $b),
                'published_at_desc' => -$this->cmpPublished($a, $b),
                'view_count_asc' => ($a['view_count'] ?? 0) <=> ($b['view_count'] ?? 0),
                'view_count_desc' => ($b['view_count'] ?? 0) <=> ($a['view_count'] ?? 0),
                'title_asc' => strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? '')),
                default => -$this->cmpPublished($a, $b),
            };
        });
        $this->displayRows = $rows;
    }

    private function cmpPublished(array $a, array $b): int
    {
        $ta = strtotime((string) ($a['published_at'] ?? '')) ?: 0;
        $tb = strtotime((string) ($b['published_at'] ?? '')) ?: 0;

        return $ta <=> $tb;
    }

    public function exportFile(): ?StreamedResponse
    {
        $state = $this->form->getState();
        $columns = $state['export_columns'] ?? [];
        if (! is_array($columns) || $columns === []) {
            $columns = array_keys(YoutubeExportColumnDefinitions::LABELS);
        }
        $columns = array_values(array_filter(
            $columns,
            fn (string $c): bool => array_key_exists($c, YoutubeExportColumnDefinitions::LABELS),
        ));
        if ($columns === []) {
            $columns = array_keys(YoutubeExportColumnDefinitions::LABELS);
        }

        $labels = YoutubeExportColumnDefinitions::LABELS;
        try {
            $params = app(YoutubeExportFormStateMapper::class)->toApiParams($state);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Export fehlgeschlagen')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }

        $rows = $this->tableRows;
        if ($rows === []) {
            try {
                $max = (int) ($state['max_videos'] ?? 50);
                $rows = app(YoutubeChannelExportService::class)->fetchVideos($params, $max);
            } catch (Throwable $e) {
                Notification::make()
                    ->title('Export fehlgeschlagen')
                    ->body($e->getMessage())
                    ->danger()
                    ->send();

                return null;
            }
        }

        $base = YoutubeExportColumnDefinitions::filenameBase($rows, $params);
        $ts = date('Y-m-d-His');
        $format = (string) ($state['export_format'] ?? 'csv');

        if ($format === 'xlsx') {
            $binary = YoutubeTabularExport::xlsxBinary($rows, $columns, $labels);
            $filename = $base.'-'.$ts.'.xlsx';

            return response()->streamDownload(
                static function () use ($binary): void {
                    echo $binary;
                },
                $filename,
                [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ],
            );
        }

        $delimiter = (string) ($state['csv_delimiter'] ?? 'semicolon');
        $delimiterChar = $delimiter === 'comma' ? ',' : ';';
        $csv = YoutubeTabularExport::csvContent($rows, $columns, $labels, $delimiterChar);
        $filename = $base.'-'.$ts.'.csv';

        return response()->streamDownload(
            static function () use ($csv): void {
                echo $csv;
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ],
        );
    }

    public function saveSnapshot(): void
    {
        $state = $this->form->getState();
        $label = trim((string) ($state['snapshot_label'] ?? ''));
        if ($label === '') {
            Notification::make()
                ->title('Bitte einen Namen für den Snapshot eingeben.')
                ->warning()
                ->send();

            return;
        }
        if ($this->tableRows === []) {
            Notification::make()
                ->title('Zuerst „Inhalt laden“.')
                ->warning()
                ->send();

            return;
        }

        YoutubeMetricSnapshot::query()->create([
            'user_id' => auth()->id(),
            'label' => $label,
            'rows' => $this->tableRows,
            'form_context' => $state,
        ]);

        Notification::make()
            ->title('Snapshot gespeichert.')
            ->success()
            ->send();
    }

    public function compareSnapshots(): void
    {
        $state = $this->form->getState();
        $a = $state['compare_snapshot_a'] ?? null;
        $b = $state['compare_snapshot_b'] ?? null;
        if ($a === null || $b === null || $a === $b) {
            Notification::make()
                ->title('Bitte zwei verschiedene Snapshots wählen.')
                ->warning()
                ->send();

            return;
        }

        $sa = YoutubeMetricSnapshot::query()
            ->where('user_id', auth()->id())
            ->whereKey($a)
            ->first();
        $sb = YoutubeMetricSnapshot::query()
            ->where('user_id', auth()->id())
            ->whereKey($b)
            ->first();
        if ($sa === null || $sb === null) {
            Notification::make()
                ->title('Snapshot nicht gefunden.')
                ->danger()
                ->send();

            return;
        }

        $rowsA = is_array($sa->rows) ? $sa->rows : [];
        $rowsB = is_array($sb->rows) ? $sb->rows : [];
        $mapA = [];
        foreach ($rowsA as $r) {
            if (isset($r['video_id'])) {
                $mapA[(string) $r['video_id']] = $r;
            }
        }
        $mapB = [];
        foreach ($rowsB as $r) {
            if (isset($r['video_id'])) {
                $mapB[(string) $r['video_id']] = $r;
            }
        }
        $ids = array_unique([...array_keys($mapA), ...array_keys($mapB)]);
        $diff = [];
        foreach ($ids as $vid) {
            $va = isset($mapA[$vid]['view_count']) ? (int) $mapA[$vid]['view_count'] : null;
            $vb = isset($mapB[$vid]['view_count']) ? (int) $mapB[$vid]['view_count'] : null;
            if ($va !== $vb) {
                $title = $mapA[$vid]['title'] ?? ($mapB[$vid]['title'] ?? '');
                $diff[] = [
                    'video_id' => $vid,
                    'title' => $title,
                    'views_a' => $va,
                    'views_b' => $vb,
                    'delta' => ($va !== null && $vb !== null) ? ($vb - $va) : null,
                ];
            }
        }
        $this->diffRows = $diff;
        Notification::make()
            ->title(count($diff).' Unterschiede bei Aufrufzahlen.')
            ->success()
            ->send();
    }

    public function createSchedule(): void
    {
        $state = $this->form->getState();
        $label = trim((string) ($state['schedule_label'] ?? ''));
        $email = trim((string) ($state['schedule_email'] ?? ''));
        if ($label === '' || $email === '') {
            Notification::make()
                ->title('Bezeichnung und Empfänger-E-Mail sind erforderlich.')
                ->warning()
                ->send();

            return;
        }

        $hour = min(23, max(0, (int) ($state['schedule_hour_utc'] ?? 6)));
        $freq = (string) ($state['schedule_frequency'] ?? 'weekly');
        $next = $freq === 'daily'
            ? now()->utc()->addDay()->setTime($hour, 0, 0)
            : now()->utc()->addWeek()->setTime($hour, 0, 0);

        YoutubeExportSchedule::query()->create([
            'user_id' => auth()->id(),
            'label' => $label,
            'form_payload' => $state,
            'recipient_email' => $email,
            'frequency' => $freq,
            'hour_utc' => $hour,
            'weekday' => null,
            'enabled' => true,
            'next_run_at' => $next,
        ]);

        Notification::make()
            ->title('Planung gespeichert. Nächster Lauf (UTC): '.$next->format('Y-m-d H:i').'.')
            ->success()
            ->send();
    }
}
