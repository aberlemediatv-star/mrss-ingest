<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Model\FeedItem;

/**
 * Recursively lists media files under a Dropbox path.
 * Params: path (default ""), max (optional)
 */
final class DropboxSource implements SourceInterface
{
    private const VIDEO_EXT = ['mp4', 'webm', 'mkv', 'mov', 'm4v', 'avi', 'mp3', 'm4a', 'wav', 'aac', 'ogg'];

    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    public function defaultFeedTitle(array $params): string
    {
        $p = $params['path'] ?? '';

        return 'Dropbox: ' . ($p !== '' ? $p : '/');
    }

    public function fetchItems(array $params): array
    {
        $token = $params['dropbox_access_token'] ?? $this->config->dropboxAccessToken;
        if ($token === null || $token === '') {
            throw new \RuntimeException('Dropbox token missing (DROPBOX_ACCESS_TOKEN or API-Konto)');
        }

        $rootPath = (string) ($params['path'] ?? '');
        $max = min(500, max(1, (int) ($params['max'] ?? 100)));
        $items = [];
        $this->walk($token, $rootPath, $max, $items);

        return $items;
    }

    /**
     * @param list<FeedItem> $out
     */
    private function walk(string $token, string $path, int $max, array &$out): void
    {
        if (count($out) >= $max) {
            return;
        }

        $r = $this->http->post('https://api.dropboxapi.com/2/files/list_folder', [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'path' => $path === '' ? '' : $path,
                'recursive' => false,
                'include_media_info' => true,
            ],
        ]);
        $data = json_decode((string) $r->getBody(), true);
        $this->processEntries($token, $data, $max, $out);

        $cursor = $data['cursor'] ?? null;
        while (($data['has_more'] ?? false) && $cursor !== null && count($out) < $max) {
            $r = $this->http->post('https://api.dropboxapi.com/2/files/list_folder/continue', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type' => 'application/json',
                ],
                'json' => ['cursor' => $cursor],
            ]);
            $data = json_decode((string) $r->getBody(), true);
            $this->processEntries($token, $data, $max, $out);
            $cursor = $data['cursor'] ?? null;
        }
    }

    private function processEntries(string $token, array $data, int $max, array &$out): void
    {
        foreach ($data['entries'] ?? [] as $entry) {
            if (count($out) >= $max) {
                return;
            }
            $tag = $entry['.tag'] ?? '';
            if ($tag === 'folder') {
                $this->walk($token, $entry['path_display'] ?? $entry['path_lower'] ?? '', $max, $out);

                continue;
            }
            if ($tag !== 'file') {
                continue;
            }
            $name = $entry['name'] ?? '';
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, self::VIDEO_EXT, true)) {
                continue;
            }

            $pathLower = $entry['path_lower'] ?? '';
            $link = $this->getTemporaryLink($token, $pathLower);
            $clientModified = isset($entry['client_modified']) ? new \DateTimeImmutable($entry['client_modified']) : null;

            $out[] = new FeedItem(
                id: 'dropbox:' . $pathLower,
                title: $name,
                link: $link,
                description: null,
                publishedAt: $clientModified,
                mediaUrl: $link,
                mediaType: $this->mimeFromExt($ext),
                thumbnailUrl: null,
                durationSeconds: null,
            );
        }
    }

    private function getTemporaryLink(string $token, string $pathLower): string
    {
        $r = $this->http->post('https://api.dropboxapi.com/2/files/get_temporary_link', [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ],
            'json' => ['path' => $pathLower],
        ]);
        $data = json_decode((string) $r->getBody(), true);

        return $data['link'] ?? 'https://www.dropbox.com';
    }

    private function mimeFromExt(string $ext): string
    {
        return match ($ext) {
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mp3' => 'audio/mpeg',
            default => 'application/octet-stream',
        };
    }
}
