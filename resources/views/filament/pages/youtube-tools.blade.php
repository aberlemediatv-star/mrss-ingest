<x-filament-panels::page>
    {{ $this->content }}

    @if (! empty($this->displayRows) && ! empty($this->visibleColumns))
        <x-filament::section
            class="mt-6"
            :heading="count($this->displayRows) . ' Video(s)'"
            description="Vorschau (Sortierung / Filter oben). Leere Liste → Filter prüfen."
            icon="heroicon-o-table-cells"
        >
            <div class="max-h-[min(32rem,70vh)] overflow-auto rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full min-w-[48rem] divide-y divide-gray-200 text-start text-sm dark:divide-white/10">
                    <thead class="sticky top-0 z-10 bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-3 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-400">#</th>
                            @foreach ($this->visibleColumns as $col)
                                <th scope="col" class="whitespace-nowrap px-3 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-400">
                                    {{ \App\Support\YoutubeExportColumnDefinitions::LABELS[$col] ?? $col }}
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($this->displayRows as $idx => $row)
                            <tr class="{{ $idx % 2 === 0 ? 'bg-white dark:bg-gray-900' : 'bg-gray-50/50 dark:bg-white/[0.02]' }} hover:bg-primary-50 dark:hover:bg-primary-950/30 transition-colors">
                                <td class="whitespace-nowrap px-3 py-2 align-top font-mono text-xs text-gray-400">{{ $idx + 1 }}</td>
                                @foreach ($this->visibleColumns as $col)
                                    <td class="max-w-xs truncate px-3 py-2 align-top text-gray-700 dark:text-gray-300" title="{{ is_scalar($row[$col] ?? null) ? (string) ($row[$col] ?? '') : '' }}">
                                        @php($v = $row[$col] ?? '')
                                        @if (is_bool($v))
                                            <x-filament::badge :color="$v ? 'success' : 'gray'" size="sm">{{ $v ? 'Ja' : 'Nein' }}</x-filament::badge>
                                        @elseif ($v === null)
                                            <span class="text-gray-300 dark:text-gray-600">—</span>
                                        @elseif (in_array($col, ['view_count', 'like_count', 'comment_count', 'duration_seconds']))
                                            <span class="font-mono tabular-nums">{{ number_format((int) $v, 0, ',', '.') }}</span>
                                        @elseif ($col === 'url' && is_string($v) && str_starts_with($v, 'http'))
                                            <a href="{{ $v }}" target="_blank" rel="noopener" class="text-primary-600 underline decoration-primary-300 hover:text-primary-500">Link</a>
                                        @else
                                            {{ \Illuminate\Support\Str::limit((string) $v, 100) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @elseif (! empty($this->tableRows) && empty($this->displayRows))
        <x-filament::section class="mt-6" heading="Keine Treffer">
            <p class="text-sm text-gray-500 dark:text-gray-400">Alle Videos wurden herausgefiltert. Prüfe den Mindest-Aufrufe-Filter in Abschnitt 3.</p>
        </x-filament::section>
    @endif

    @if (! empty($this->diffRows))
        <x-filament::section
            class="mt-6"
            :heading="count($this->diffRows) . ' Unterschiede'"
            description="Snapshot A vs. B — nur Zeilen mit abweichender Aufrufzahl."
            icon="heroicon-o-chart-bar"
        >
            <div class="max-h-[min(24rem,50vh)] overflow-auto rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full min-w-[36rem] divide-y divide-gray-200 text-start text-sm dark:divide-white/10">
                    <thead class="sticky top-0 z-10 bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th class="px-3 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-400">Video-ID</th>
                            <th class="px-3 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-400">Titel</th>
                            <th class="px-3 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">Aufrufe A</th>
                            <th class="px-3 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">Aufrufe B</th>
                            <th class="px-3 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">Δ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($this->diffRows as $idx => $d)
                            @php($delta = $d['delta'] ?? null)
                            <tr class="{{ $idx % 2 === 0 ? 'bg-white dark:bg-gray-900' : 'bg-gray-50/50 dark:bg-white/[0.02]' }}">
                                <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ $d['video_id'] }}</td>
                                <td class="max-w-xs truncate px-3 py-2">{{ \Illuminate\Support\Str::limit((string) ($d['title'] ?? ''), 70) }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $d['views_a'] !== null ? number_format($d['views_a'], 0, ',', '.') : '—' }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $d['views_b'] !== null ? number_format($d['views_b'], 0, ',', '.') : '—' }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold {{ $delta !== null && $delta > 0 ? 'text-emerald-600 dark:text-emerald-400' : ($delta !== null && $delta < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-400') }}">
                                    @if ($delta !== null)
                                        {{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 0, ',', '.') }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
