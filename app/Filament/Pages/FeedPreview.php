<?php

namespace App\Filament\Pages;

use App\Models\FeedChannel;
use App\Support\TenantAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
use MrssIngest\FeedGenerator;
use Throwable;

/**
 * @property-read Schema $form
 */
class FeedPreview extends Page
{
    protected string $view = 'filament-panels::pages.page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    protected static bool $shouldRegisterNavigation = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static string|\UnitEnum|null $navigationGroup = 'Feeds & Ausgabe';

    protected static ?string $navigationLabel = 'Feed-Vorschau';

    protected static ?int $navigationSort = 15;

    public static function canAccess(): bool
    {
        return true;
    }

    public function getTitle(): string|Htmlable
    {
        return 'Feed-Vorschau';
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Öffentlichen Feed als XML/HTML ansehen';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Wählen Sie einen Ausgabe-Feed und erzeugen Sie eine Vorschau wie unter der öffentlichen URL. Gespeicherte Fehler stammen vom letzten geplanten Refresh bzw. der FTP-Lieferung.';
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Feed auswählen')
                    ->icon(Heroicon::OutlinedRss)
                    ->schema([
                        Select::make('feed_channel_id')
                            ->label('Ausgabe-Feed')
                            ->options(fn (): array => $this->feedChannelOptions())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                $this->loadChannelMeta($state);
                            }),
                    ]),
                Section::make('Letzte Fehler')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->description('Vom letzten geplanten Refresh bzw. der FTP-Lieferung. Leer = fehlerfrei.')
                    ->collapsed()
                    ->schema([
                        Textarea::make('last_refresh_error')
                            ->label('Refresh-Fehler')
                            ->rows(3)
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Kein Fehler'),
                        Textarea::make('last_ftp_error')
                            ->label('FTP-Fehler')
                            ->rows(3)
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Kein Fehler'),
                    ])
                    ->columns(2),
                Section::make('Vorschau')
                    ->icon(Heroicon::OutlinedCodeBracket)
                    ->description('Erzeugt die Feed-Ausgabe wie unter /feed/{slug}. Kann bei vielen Einträgen einige Sekunden dauern.')
                    ->schema([
                        Textarea::make('preview_xml')
                            ->label('XML / Quelltext')
                            ->rows(20)
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Noch keine Vorschau generiert.')
                            ->extraAttributes(['class' => 'font-mono text-xs'])
                            ->columnSpanFull(),
                        Textarea::make('preview_html_escape')
                            ->label('HTML-escaped Ansicht')
                            ->rows(10)
                            ->disabled()
                            ->dehydrated(false)
                            ->extraAttributes(['class' => 'font-mono text-xs'])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * @return array<int|string, string>
     */
    private function feedChannelOptions(): array
    {
        $q = FeedChannel::query()->orderBy('name');
        if ($cid = TenantAccess::customerIdForQuery()) {
            $q->where('customer_id', $cid);
        }

        return $q->pluck('name', 'id')->all();
    }

    private function loadChannelMeta(?string $id): void
    {
        if ($id === null || $id === '') {
            $this->data['last_refresh_error'] = null;
            $this->data['last_ftp_error'] = null;

            return;
        }

        $ch = FeedChannel::query()->find($id);
        if ($ch === null) {
            return;
        }

        $this->data['last_refresh_error'] = $ch->last_refresh_error;
        $this->data['last_ftp_error'] = $ch->last_ftp_error;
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
            ->livewireSubmitHandler('generate')
            ->footer([
                Actions::make([
                    Action::make('generate')
                        ->label('Vorschau jetzt generieren')
                        ->submit('generate')
                        ->icon(Heroicon::OutlinedArrowPath),
                ])
                    ->alignment(Alignment::Start)
                    ->fullWidth(false)
                    ->key('form-actions'),
            ]);
    }

    public function generate(): void
    {
        $state = $this->form->getState();
        $id = $state['feed_channel_id'] ?? null;
        if ($id === null || $id === '') {
            Notification::make()
                ->title('Bitte einen Feed wählen.')
                ->warning()
                ->send();

            return;
        }

        $channel = FeedChannel::query()
            ->with('credentialAccount')
            ->find($id);
        if ($channel === null) {
            Notification::make()
                ->title('Feed nicht gefunden.')
                ->danger()
                ->send();

            return;
        }

        $tenantCid = TenantAccess::customerIdForQuery();
        if ($tenantCid !== null && (int) $channel->customer_id !== $tenantCid) {
            Notification::make()
                ->title('Zugriff verweigert')
                ->danger()
                ->send();

            return;
        }

        $selfUrl = rtrim((string) config('app.url'), '/').'/feed/'.$channel->slug;

        try {
            $xml = app(FeedGenerator::class)->buildFromChannel($channel, $selfUrl);
            $escaped = htmlspecialchars($xml, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $fresh = $channel->fresh();
            $this->form->fill(array_merge($this->form->getState(), [
                'preview_xml' => $xml,
                'preview_html_escape' => $escaped,
                'last_refresh_error' => $fresh?->last_refresh_error,
                'last_ftp_error' => $fresh?->last_ftp_error,
            ]));
            Notification::make()
                ->title('Vorschau erzeugt.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title('Vorschau fehlgeschlagen')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
