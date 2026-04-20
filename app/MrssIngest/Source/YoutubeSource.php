<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Model\FeedItem;

/**
 * YouTube channel → latest uploads via Data API v3.
 * Params: channel_id (UC…) OR handle (@name) OR custom_url
 */
final class YoutubeSource implements SourceInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    public function defaultFeedTitle(array $params): string
    {
        return 'YouTube: ' . ($params['channel_id'] ?? $params['handle'] ?? 'channel');
    }

    public function fetchItems(array $params): array
    {
        $key = $params['youtube_api_key'] ?? $this->config->youtubeApiKey;
        if ($key === null || $key === '') {
            throw new \RuntimeException('YouTube API key missing (YOUTUBE_API_KEY or API-Konto)');
        }

        $channelId = $params['channel_id'] ?? null;
        $handle = $params['handle'] ?? null;

        if ($channelId === null && $handle !== null) {
            $h = ltrim((string) $handle, '@');
            $r = $this->http->get('https://www.googleapis.com/youtube/v3/channels', [
                'query' => [
                    'part' => 'id',
                    'forHandle' => $h,
                    'key' => $key,
                ],
            ]);
            $data = json_decode((string) $r->getBody(), true);
            $channelId = $data['items'][0]['id'] ?? null;
        }

        if ($channelId === null && isset($params['username'])) {
            $r = $this->http->get('https://www.googleapis.com/youtube/v3/channels', [
                'query' => [
                    'part' => 'id',
                    'forUsername' => $params['username'],
                    'key' => $key,
                ],
            ]);
            $data = json_decode((string) $r->getBody(), true);
            $channelId = $data['items'][0]['id'] ?? null;
        }

        if ($channelId === null) {
            throw new \InvalidArgumentException('Provide channel_id, handle, or username');
        }

        $r = $this->http->get('https://www.googleapis.com/youtube/v3/channels', [
            'query' => [
                'part' => 'contentDetails',
                'id' => $channelId,
                'key' => $key,
            ],
        ]);
        $ch = json_decode((string) $r->getBody(), true);
        $uploads = $ch['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ?? null;
        if ($uploads === null) {
            throw new \RuntimeException('Could not resolve uploads playlist for channel');
        }

        $max = min(50, max(1, (int) ($params['max'] ?? 25)));

        $r = $this->http->get('https://www.googleapis.com/youtube/v3/playlistItems', [
            'query' => [
                'part' => 'snippet,contentDetails',
                'playlistId' => $uploads,
                'maxResults' => $max,
                'key' => $key,
            ],
        ]);
        $list = json_decode((string) $r->getBody(), true);
        $videoIds = [];
        foreach ($list['items'] ?? [] as $row) {
            $vid = $row['contentDetails']['videoId'] ?? null;
            if ($vid !== null) {
                $videoIds[] = $vid;
            }
        }

        if ($videoIds === []) {
            return [];
        }

        $r = $this->http->get('https://www.googleapis.com/youtube/v3/videos', [
            'query' => [
                'part' => 'snippet,contentDetails',
                'id' => implode(',', $videoIds),
                'key' => $key,
            ],
        ]);
        $videos = json_decode((string) $r->getBody(), true);

        $items = [];
        foreach ($videos['items'] ?? [] as $v) {
            $id = $v['id'];
            $sn = $v['snippet'];
            $dur = $v['contentDetails']['duration'] ?? null;
            $seconds = $dur !== null ? $this->parseIso8601Duration($dur) : null;
            $thumbs = $sn['thumbnails'] ?? [];
            $thumb = $thumbs['high']['url'] ?? $thumbs['medium']['url'] ?? $thumbs['default']['url'] ?? null;
            $published = isset($sn['publishedAt']) ? new \DateTimeImmutable($sn['publishedAt']) : null;

            $items[] = new FeedItem(
                id: 'youtube:' . $id,
                title: $sn['title'] ?? $id,
                link: 'https://www.youtube.com/watch?v=' . $id,
                description: $sn['description'] ?? null,
                publishedAt: $published,
                mediaUrl: 'https://www.youtube.com/watch?v=' . $id,
                mediaType: 'text/html',
                thumbnailUrl: $thumb,
                durationSeconds: $seconds,
            );
        }

        return $items;
    }

    private function parseIso8601Duration(string $iso): ?int
    {
        if (!preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $iso, $m)) {
            return null;
        }
        $h = (int) ($m[1] ?? 0);
        $min = (int) ($m[2] ?? 0);
        $s = (int) ($m[3] ?? 0);

        return $h * 3600 + $min * 60 + $s;
    }
}
