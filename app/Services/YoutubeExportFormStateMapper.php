<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FeedChannel;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Formularzustand der YouTube-Tools → API-Parameter (wiederverwendbar für Jobs).
 */
final class YoutubeExportFormStateMapper
{
    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function toApiParams(array $state): array
    {
        $listSource = (string) ($state['list_source'] ?? 'uploads');
        if ($listSource === 'playlist') {
            $raw = isset($state['playlist_input']) ? trim((string) $state['playlist_input']) : '';
            $pid = YoutubeChannelExportService::parsePlaylistIdFromInput($raw);
            if ($pid === null) {
                throw new \InvalidArgumentException('Ungültige Playlist-ID oder -URL.');
            }

            return $this->mergeApiKey([
                'list_source' => 'playlist',
                'playlist_id' => $pid,
            ], $state);
        }

        $params = [
            'list_source' => 'uploads',
        ];

        $mode = $state['mode'] ?? 'manual';
        if ($mode === 'from_feed') {
            $id = $state['feed_channel_id'] ?? null;
            if ($id === null || $id === '') {
                throw new \InvalidArgumentException('Bitte einen YouTube-Ausgabe-Feed wählen.');
            }
            $channel = FeedChannel::query()
                ->where('source_type', 'youtube')
                ->whereKey($id)
                ->when(
                    TenantAccess::customerIdForQuery(),
                    fn (Builder $q, int $cid): Builder => $q->where('customer_id', $cid),
                )
                ->with('credentialAccount')
                ->firstOrFail();

            return array_merge($params, $this->paramsFromFeedChannel($channel));
        }

        $channelId = isset($state['channel_id']) ? trim((string) $state['channel_id']) : '';
        $handle = isset($state['handle']) ? trim((string) $state['handle']) : '';
        $username = isset($state['username']) ? trim((string) $state['username']) : '';

        if ($channelId === '' && $handle === '' && $username === '') {
            throw new \InvalidArgumentException('Bitte Kanal-ID, Handle oder Benutzername angeben.');
        }

        $query = array_merge($params, array_filter([
            'channel_id' => $channelId !== '' ? $channelId : null,
            'handle' => $handle !== '' ? $handle : null,
            'username' => $username !== '' ? $username : null,
        ], fn ($v) => $v !== null && $v !== ''));

        return $this->mergeApiKey($query, $state);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function mergeApiKey(array $base, array $state): array
    {
        $k = config('mrss.youtube_api_key');
        if (is_string($k) && $k !== '') {
            $base['youtube_api_key'] = $k;
        }

        return $base;
    }

    private function paramsFromFeedChannel(FeedChannel $channel): array
    {
        $params = is_array($channel->source_params) ? $channel->source_params : [];
        $playlistRaw = isset($params['playlist_id']) ? trim((string) $params['playlist_id']) : '';
        if ($playlistRaw !== '') {
            $pid = YoutubeChannelExportService::parsePlaylistIdFromInput($playlistRaw);
            if ($pid !== null) {
                return [
                    'list_source' => 'playlist',
                    'playlist_id' => $pid,
                    'youtube_api_key' => $this->resolveKeyForFeed($channel),
                ];
            }
        }

        $identifiers = [
            'channel_id' => isset($params['channel_id']) && (string) $params['channel_id'] !== '' ? (string) $params['channel_id'] : null,
            'handle' => isset($params['handle']) && (string) $params['handle'] !== '' ? (string) $params['handle'] : null,
            'username' => isset($params['username']) && (string) $params['username'] !== '' ? (string) $params['username'] : null,
        ];
        $identifiers = array_filter($identifiers, fn ($v) => $v !== null && $v !== '');

        $merged = array_merge([
            'source' => 'youtube',
        ], $identifiers);

        if ($channel->credential_account_id !== null && $channel->credentialAccount !== null) {
            $merged = app(CredentialMergeService::class)->merge($channel->credentialAccount, $merged);
        }

        $k = config('mrss.youtube_api_key');
        if (empty($merged['youtube_api_key']) && is_string($k) && $k !== '') {
            $merged['youtube_api_key'] = $k;
        }

        if (empty($merged['youtube_api_key'])) {
            throw new \RuntimeException('Kein YouTube-API-Key: API-Konto am Feed hinterlegen oder global unter API-Schlüssel / .env.');
        }

        if ($identifiers === []) {
            throw new \InvalidArgumentException('Im gewählten Feed fehlen Kanal-ID, Handle oder Benutzername (oder gültige playlist_id).');
        }

        return [
            'list_source' => 'uploads',
            'youtube_api_key' => $merged['youtube_api_key'],
            ...$identifiers,
        ];
    }

    private function resolveKeyForFeed(FeedChannel $channel): string
    {
        $merged = [
            'source' => 'youtube',
        ];
        if ($channel->credential_account_id !== null && $channel->credentialAccount !== null) {
            $merged = app(CredentialMergeService::class)->merge($channel->credentialAccount, $merged);
        }
        $k = $merged['youtube_api_key'] ?? config('mrss.youtube_api_key');
        if (! is_string($k) || $k === '') {
            throw new \RuntimeException('Kein YouTube-API-Key: API-Konto am Feed hinterlegen oder global unter API-Schlüssel / .env.');
        }

        return $k;
    }
}
