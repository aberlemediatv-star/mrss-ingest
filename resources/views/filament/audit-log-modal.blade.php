<div class="space-y-6 text-sm">
    <div class="grid grid-cols-2 gap-4 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5 sm:grid-cols-4">
        <div>
            <div class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Ereignis</div>
            <div class="mt-1">
                <span @class([
                    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset',
                    'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-400 dark:ring-emerald-400/20' => $log->event === 'created',
                    'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-400 dark:ring-amber-400/20' => $log->event === 'updated',
                    'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-400/10 dark:text-red-400 dark:ring-red-400/20' => $log->event === 'deleted',
                    'bg-gray-50 text-gray-700 ring-gray-600/20 dark:bg-gray-400/10 dark:text-gray-400 dark:ring-gray-400/20' => ! in_array($log->event, ['created', 'updated', 'deleted']),
                ])>{{ $log->event }}</span>
            </div>
        </div>
        <div>
            <div class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Objekt</div>
            <div class="mt-1 font-mono text-xs">{{ class_basename($log->auditable_type ?? '') }} #{{ $log->auditable_id }}</div>
        </div>
        <div>
            <div class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Benutzer</div>
            <div class="mt-1">{{ $log->user?->email ?? '—' }}</div>
        </div>
        <div>
            <div class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Zeitpunkt</div>
            <div class="mt-1">{{ $log->created_at?->format('d.m.Y H:i:s') ?? '—' }}</div>
        </div>
    </div>

    @if ($log->event === 'updated' && ! empty($log->old_values) && ! empty($log->new_values))
        @php
            $keys = array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? [])));
            sort($keys);
        @endphp
        <div>
            <h4 class="mb-2 font-semibold text-gray-950 dark:text-white">Geänderte Felder</h4>
            <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th class="px-4 py-2 text-left font-medium text-gray-600 dark:text-gray-400">Feld</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600 dark:text-gray-400">Vorher</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-600 dark:text-gray-400">Nachher</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($keys as $key)
                            @php
                                $old = $log->old_values[$key] ?? null;
                                $new = $log->new_values[$key] ?? null;
                            @endphp
                            @if ($old !== $new)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-2 font-mono text-xs font-medium text-gray-700 dark:text-gray-300">{{ $key }}</td>
                                    <td class="max-w-xs truncate px-4 py-2 text-red-600 dark:text-red-400">
                                        <span class="font-mono text-xs">{{ is_array($old) ? json_encode($old, JSON_UNESCAPED_UNICODE) : ($old ?? '—') }}</span>
                                    </td>
                                    <td class="max-w-xs truncate px-4 py-2 text-emerald-600 dark:text-emerald-400">
                                        <span class="font-mono text-xs">{{ is_array($new) ? json_encode($new, JSON_UNESCAPED_UNICODE) : ($new ?? '—') }}</span>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @if (! empty($log->old_values))
                <div>
                    <h4 class="mb-2 font-semibold text-gray-950 dark:text-white">Vorher</h4>
                    <pre class="max-h-64 overflow-auto rounded-lg border border-gray-200 bg-gray-50 p-3 font-mono text-xs dark:border-white/10 dark:bg-white/5">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            @endif
            @if (! empty($log->new_values))
                <div>
                    <h4 class="mb-2 font-semibold text-gray-950 dark:text-white">{{ $log->event === 'created' ? 'Werte' : 'Nachher' }}</h4>
                    <pre class="max-h-64 overflow-auto rounded-lg border border-gray-200 bg-gray-50 p-3 font-mono text-xs dark:border-white/10 dark:bg-white/5">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            @endif
        </div>
    @endif

    @if ($log->ip_address)
        <div class="text-xs text-gray-400">IP: {{ $log->ip_address }}</div>
    @endif
</div>
