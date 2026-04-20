<?php

declare(strict_types=1);

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;

/**
 * Lädt YouTube-Videos (Uploads-Playlist oder beliebige Playlist) inkl. Statistiken & Status für Exporte/Listen.
 */
final class YoutubeChannelExportService
{
    private const CACHE_TTL_SECONDS = 120;

    public function __construct(
        private readonly Client $http,
    ) {}

    /**
     * @param  array<string, mixed>  $params  youtube_api_key, list_source (uploads|playlist), playlist_id?, channel_id/handle/username
     * @return list<array<string, mixed>>
     */
    public function fetchVideos(array $params, int $maxVideos): array
    {
        $maxVideos = max(1, min(500, $maxVideos));
        $key = $this->resolveApiKey($params);
        $listSource = (string) ($params['list_source'] ?? 'uploads');

        $cachePayload = [
            'key_hash' => sha1($key),
            'list_source' => $listSource,
            'playlist_id' => $params['playlist_id'] ?? null,
            'channel_id' => $params['channel_id'] ?? null,
            'handle' => $params['handle'] ?? null,
            'username' => $params['username'] ?? null,
            'max' => $maxVideos,
        ];
        $cacheKey = 'yt_tools_v1:'.sha1(json_encode($cachePayload));

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($key, $params, $maxVideos, $listSource): array {
            return $this->fetchVideosUncached($key, $params, $maxVideos, $listSource);
        });
    }

    /**
     * @deprecated use fetchVideos()
     *
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    public function fetchChannelVideos(array $params, int $maxVideos): array
    {
        $params['list_source'] = $params['list_source'] ?? 'uploads';

        return $this->fetchVideos($params, $maxVideos);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveApiKey(array $params): string
    {
        $key = $params['youtube_api_key'] ?? null;
        if ($key === null || $key === '') {
            $key = config('mrss.youtube_api_key');
        }
        if ($key === null || $key === '') {
            throw new \RuntimeException('YouTube API-Key fehlt (API-Schlüssel-Seite oder .env / YOUTUBE_API_KEY).');
        }

        return (string) $key;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function fetchVideosUncached(string $key, array $params, int $maxVideos, string $listSource): array
    {
        if ($listSource === 'playlist') {
            $playlistId = isset($params['playlist_id']) ? trim((string) $params['playlist_id']) : '';
            if ($playlistId === '') {
                throw new \InvalidArgumentException('Bitte eine Playlist-ID oder -URL angeben.');
            }
            $videoIds = $this->collectVideoIdsFromPlaylist($key, $playlistId, $maxVideos);
        } else {
            $channelId = $this->resolveChannelId($key, $params);
            $uploadsPlaylistId = $this->resolveUploadsPlaylistId($key, $channelId);
            $videoIds = $this->collectVideoIdsFromPlaylist($key, $uploadsPlaylistId, $maxVideos);
        }

        if ($videoIds === []) {
            return [];
        }

        return $this->fetchVideoRows($key, $videoIds);
    }

    public static function parsePlaylistIdFromInput(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if (preg_match('/^[a-zA-Z0-9_-]{10,}$/', $input)) {
            return $input;
        }
        if (preg_match('/[&?]list=([a-zA-Z0-9_-]+)/', $input, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveChannelId(string $key, array $params): string
    {
        $channelId = isset($params['channel_id']) ? (string) $params['channel_id'] : null;
        $handle = isset($params['handle']) ? (string) $params['handle'] : null;

        if ($channelId !== null && $channelId !== '') {
            return $channelId;
        }

        if ($handle !== null && $handle !== '') {
            $h = ltrim($handle, '@');
            $data = $this->httpGetJson('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'id',
                'forHandle' => $h,
                'key' => $key,
            ]);
            $id = $data['items'][0]['id'] ?? null;
            if ($id === null) {
                throw new \RuntimeException('YouTube-Kanal für Handle nicht gefunden.');
            }

            return $id;
        }

        if (isset($params['username']) && (string) $params['username'] !== '') {
            $data = $this->httpGetJson('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'id',
                'forUsername' => (string) $params['username'],
                'key' => $key,
            ]);
            $id = $data['items'][0]['id'] ?? null;
            if ($id === null) {
                throw new \RuntimeException('YouTube-Kanal für Benutzername nicht gefunden.');
            }

            return $id;
        }

        throw new \InvalidArgumentException('Bitte channel_id, handle oder username angeben.');
    }

    private function resolveUploadsPlaylistId(string $key, string $channelId): string
    {
        $data = $this->httpGetJson('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'contentDetails',
            'id' => $channelId,
            'key' => $key,
        ]);
        $uploads = $data['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ?? null;
        if ($uploads === null) {
            throw new \RuntimeException('Upload-Playlist für diesen Kanal konnte nicht ermittelt werden.');
        }

        return $uploads;
    }

    /**
     * @return list<string>
     */
    private function collectVideoIdsFromPlaylist(string $key, string $playlistId, int $maxVideos): array
    {
        $ids = [];
        $pageToken = null;

        while (count($ids) < $maxVideos) {
            $batch = min(50, $maxVideos - count($ids));
            $query = [
                'part' => 'snippet,contentDetails',
                'playlistId' => $playlistId,
                'maxResults' => $batch,
                'key' => $key,
            ];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $data = $this->httpGetJson('https://www.googleapis.com/youtube/v3/playlistItems', $query);
            foreach ($data['items'] ?? [] as $row) {
                $vid = $row['contentDetails']['videoId'] ?? null;
                if ($vid !== null) {
                    $ids[] = $vid;
                }
                if (count($ids) >= $maxVideos) {
                    break;
                }
            }

            $pageToken = $data['nextPageToken'] ?? null;
            if ($pageToken === null || ($data['items'] ?? []) === []) {
                break;
            }
        }

        return $ids;
    }

    /**
     * @param  list<string>  $videoIds
     * @return list<array<string, mixed>>
     */
    private function fetchVideoRows(string $key, array $videoIds): array
    {
        $rows = [];
        foreach (array_chunk($videoIds, 50) as $chunk) {
            $data = $this->httpGetJson('https://www.googleapis.com/youtube/v3/videos', [
                'part' => 'snippet,contentDetails,statistics,status',
                'id' => implode(',', $chunk),
                'key' => $key,
            ]);
            foreach ($data['items'] ?? [] as $v) {
                $rows[] = $this->normalizeVideoRow($v);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function normalizeVideoRow(array $v): array
    {
        $id = $v['id'] ?? '';
        $sn = $v['snippet'] ?? [];
        $cd = $v['contentDetails'] ?? [];
        $st = $v['statistics'] ?? [];
        $status = $v['status'] ?? [];

        $dur = $cd['duration'] ?? null;
        $seconds = is_string($dur) ? $this->parseIso8601Duration($dur) : null;
        $thumbs = $sn['thumbnails'] ?? [];
        $thumb = $thumbs['high']['url'] ?? $thumbs['medium']['url'] ?? $thumbs['default']['url'] ?? null;
        $tags = $sn['tags'] ?? [];
        $tagsList = is_array($tags) ? $tags : [];

        $licensed = $cd['licensedContent'] ?? null;
        $embeddable = $status['embeddable'] ?? null;

        return [
            'video_id' => $id,
            'title' => $sn['title'] ?? '',
            'description' => $sn['description'] ?? '',
            'published_at' => $sn['publishedAt'] ?? '',
            'duration_iso' => is_string($dur) ? $dur : '',
            'duration_seconds' => $seconds,
            'url' => $id !== '' ? 'https://www.youtube.com/watch?v='.$id : '',
            'thumbnail_url' => $thumb,
            'channel_id' => $sn['channelId'] ?? '',
            'channel_title' => $sn['channelTitle'] ?? '',
            'view_count' => isset($st['viewCount']) ? (int) $st['viewCount'] : null,
            'like_count' => isset($st['likeCount']) ? (int) $st['likeCount'] : null,
            'comment_count' => isset($st['commentCount']) ? (int) $st['commentCount'] : null,
            'tags' => implode('|', array_map('strval', $tagsList)),
            'category_id' => $sn['categoryId'] ?? '',
            'definition' => $cd['definition'] ?? '',
            'dimension' => $cd['dimension'] ?? '',
            'caption' => isset($cd['caption']) ? ($cd['caption'] === 'true' ? 'yes' : 'no') : '',
            'licensed_content' => $licensed === true ? 'yes' : ($licensed === false ? 'no' : ''),
            'live_broadcast_content' => $sn['liveBroadcastContent'] ?? '',
            'default_language' => $sn['defaultLanguage'] ?? '',
            'default_audio_language' => $sn['defaultAudioLanguage'] ?? '',
            'embeddable' => $embeddable === true ? 'yes' : ($embeddable === false ? 'no' : ''),
            'privacy_status' => $status['privacyStatus'] ?? '',
            'license' => $status['license'] ?? '',
        ];
    }

    private function parseIso8601Duration(string $iso): ?int
    {
        if (! preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $iso, $m)) {
            return null;
        }
        $h = (int) ($m[1] ?? 0);
        $min = (int) ($m[2] ?? 0);
        $s = (int) ($m[3] ?? 0);

        return $h * 3600 + $min * 60 + $s;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function httpGetJson(string $url, array $query): array
    {
        $r = $this->http->get($url, ['query' => $query]);
        $data = json_decode((string) $r->getBody(), true);
        if (! is_array($data)) {
            throw new \RuntimeException('Ungültige Antwort von der YouTube API.');
        }
        if (isset($data['error']['message'])) {
            throw new \RuntimeException((string) $data['error']['message']);
        }

        return $data;
    }
}
