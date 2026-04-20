<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Google\GoogleAccessToken;
use MrssIngest\Model\FeedItem;

/**
 * Lists objects in a GCS bucket (video/audio by extension or content type).
 * Params: bucket (required), prefix (optional), max (optional)
 */
final class GoogleCloudStorageSource implements SourceInterface
{
    private const VIDEO_EXT = ['mp4', 'webm', 'mkv', 'mov', 'm4v', 'avi', 'mp3', 'm4a', 'wav', 'aac', 'ogg'];

    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {}

    public function defaultFeedTitle(array $params): string
    {
        return 'GCS: '.($params['bucket'] ?? '');
    }

    public function fetchItems(array $params): array
    {
        $bucket = $params['bucket'] ?? null;
        if ($bucket === null || $bucket === '') {
            throw new \InvalidArgumentException('bucket is required');
        }
        $token = null;
        if (! empty($params['google_access_token'])) {
            $token = (string) $params['google_access_token'];
        } else {
            $path = $params['google_application_credentials'] ?? $this->config->googleApplicationCredentials;
            if ($path === null || $path === '') {
                throw new \RuntimeException('GCS: OAuth-Access-Token (google_access_token) oder GOOGLE_APPLICATION_CREDENTIALS nötig');
            }
            $token = (new GoogleAccessToken($path))->getToken();
        }
        $prefix = (string) ($params['prefix'] ?? '');
        $max = min(1000, max(1, (int) ($params['max'] ?? 100)));

        $items = [];
        $pageToken = null;

        do {
            $query = ['prefix' => $prefix];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $url = 'https://storage.googleapis.com/storage/v1/b/'.rawurlencode($bucket).'/o';
            $r = $this->http->get($url, [
                'headers' => ['Authorization' => 'Bearer '.$token],
                'query' => $query,
            ]);
            $data = json_decode((string) $r->getBody(), true);

            foreach ($data['items'] ?? [] as $obj) {
                $name = $obj['name'] ?? '';
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if (! $this->isMediaObject($name, $obj)) {
                    continue;
                }
                $mediaLink = $obj['mediaLink'] ?? null;
                $selfLink = $obj['selfLink'] ?? null;
                $publicUrl = $this->guessPublicUrl($bucket, $name, $params);
                $link = $mediaLink ?? $publicUrl ?? $selfLink ?? ('gs://'.$bucket.'/'.$name);

                $updated = isset($obj['updated']) ? new \DateTimeImmutable($obj['updated']) : null;
                $items[] = new FeedItem(
                    id: 'gcs:'.$bucket.':'.$name,
                    title: basename($name),
                    link: $link,
                    description: null,
                    publishedAt: $updated,
                    mediaUrl: $mediaLink ?? $publicUrl ?? $link,
                    mediaType: $this->mimeFromName($name),
                    thumbnailUrl: null,
                    durationSeconds: null,
                );
                if (count($items) >= $max) {
                    break 2;
                }
            }
            $pageToken = $data['nextPageToken'] ?? null;
        } while ($pageToken !== null && count($items) < $max);

        return $items;
    }

    private function isMediaObject(string $name, array $obj): bool
    {
        $ct = $obj['contentType'] ?? '';
        if (is_string($ct) && (str_starts_with($ct, 'video/') || str_starts_with($ct, 'audio/'))) {
            return true;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($ext, self::VIDEO_EXT, true);
    }

    private function mimeFromName(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'mp4', 'm4v' => 'video/mp4',
            'webm' => 'video/webm',
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            default => 'application/octet-stream',
        };
    }

    /** Optional: base_url=https://storage.googleapis.com/bucket or CDN */
    private function guessPublicUrl(string $bucket, string $name, array $params): ?string
    {
        $base = $params['base_url'] ?? null;
        if ($base !== null && $base !== '') {
            return rtrim((string) $base, '/').'/'.ltrim($name, '/');
        }

        return 'https://storage.googleapis.com/'.rawurlencode($bucket).'/'.$this->encodePath($name);
    }

    private function encodePath(string $name): string
    {
        $parts = explode('/', $name);

        return implode('/', array_map(rawurlencode(...), $parts));
    }
}
