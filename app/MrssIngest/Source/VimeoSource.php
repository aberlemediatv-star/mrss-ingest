<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Model\FeedItem;

/**
 * Vimeo API: /me/videos, /users/{id}/videos, or album.
 *
 * Params:
 * - vimeo_access_token (required) or from credential account
 * - vimeo_user: "me" (default) or numeric user id / vanity name
 * - album_id: optional Vimeo album id
 * - max
 */
final class VimeoSource implements SourceInterface
{
    private const BASE = 'https://api.vimeo.com';

    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    public function defaultFeedTitle(array $params): string
    {
        $u = $params['vimeo_user'] ?? 'me';

        return 'Vimeo: '.$u;
    }

    public function fetchItems(array $params): array
    {
        $token = $params['vimeo_access_token'] ?? $this->config->vimeoAccessToken;
        if ($token === null || $token === '') {
            throw new \RuntimeException('Vimeo access token missing (API-Konto, source_params oder VIMEO_ACCESS_TOKEN)');
        }

        $max = min(100, max(1, (int) ($params['max'] ?? 50)));
        $user = (string) ($params['vimeo_user'] ?? 'me');
        $albumId = $params['album_id'] ?? null;

        if ($albumId !== null && $albumId !== '') {
            $path = '/me/albums/'.rawurlencode((string) $albumId).'/videos';
            if ($user !== 'me') {
                $path = '/users/'.rawurlencode($user).'/albums/'.rawurlencode((string) $albumId).'/videos';
            }
        } else {
            $path = $user === 'me' ? '/me/videos' : '/users/'.rawurlencode($user).'/videos';
        }

        $items = [];
        $page = 1;
        $next = null;

        do {
            $url = self::BASE.$path;
            $query = [
                'per_page' => min(100, $max - count($items)),
                'page' => $page,
                'sort' => 'date',
                'direction' => 'desc',
            ];
            if ($next !== null) {
                $url = $next;
                $query = [];
            }

            $r = $this->http->get($url, [
                'headers' => [
                    'Authorization' => 'Bearer '.$token,
                    'Accept' => 'application/vnd.vimeo.*+json;version=3.4',
                ],
                'query' => $query,
            ]);

            if ($r->getStatusCode() >= 400) {
                throw new \RuntimeException('Vimeo API error: '.$r->getStatusCode().' '.$r->getBody());
            }

            $data = json_decode((string) $r->getBody(), true);
            if (! is_array($data)) {
                break;
            }

            foreach ($data['data'] ?? [] as $video) {
                $items[] = $this->mapVideo($video);
                if (count($items) >= $max) {
                    break 2;
                }
            }

            $next = $data['paging']['next'] ?? null;
            $page++;
        } while ($next !== null && count($items) < $max && $page < 20);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $video
     */
    private function mapVideo(array $video): FeedItem
    {
        $uri = $video['uri'] ?? '';
        $id = $uri !== '' ? basename($uri) : (string) ($video['id'] ?? uniqid('vimeo_', true));
        $link = $video['link'] ?? 'https://vimeo.com/'.$id;
        $name = $video['name'] ?? $id;
        $desc = $video['description'] ?? null;
        $thumb = null;
        if (! empty($video['pictures']['sizes'])) {
            $sizes = $video['pictures']['sizes'];
            $thumb = end($sizes)['link'] ?? ($sizes[0]['link'] ?? null);
        }
        $duration = isset($video['duration']) ? (int) $video['duration'] : null;

        $mediaUrl = $link;
        if (! empty($video['download']) && is_array($video['download'])) {
            $first = $video['download'][0] ?? null;
            if (is_array($first) && ! empty($first['link'])) {
                $mediaUrl = (string) $first['link'];
            }
        }

        $published = null;
        if (! empty($video['created_time'])) {
            try {
                $published = new \DateTimeImmutable($video['created_time']);
            } catch (\Throwable) {
            }
        }

        return new FeedItem(
            id: 'vimeo:'.$id,
            title: $name,
            link: $link,
            description: is_string($desc) ? $desc : null,
            publishedAt: $published,
            mediaUrl: $mediaUrl,
            mediaType: 'video/mp4',
            thumbnailUrl: $thumb,
            durationSeconds: $duration,
        );
    }
}
