<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Google\GoogleAccessToken;
use MrssIngest\Model\FeedItem;

/**
 * Lists video/audio files in a shared Drive folder.
 * Params: folder_id (required), max (optional)
 */
final class GoogleDriveSource implements SourceInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    public function defaultFeedTitle(array $params): string
    {
        return 'Google Drive: ' . ($params['folder_id'] ?? 'folder');
    }

    public function fetchItems(array $params): array
    {
        $folderId = $params['folder_id'] ?? null;
        if ($folderId === null || $folderId === '') {
            throw new \InvalidArgumentException('folder_id is required');
        }

        $token = $this->bearerToken($params);
        $max = min(100, max(1, (int) ($params['max'] ?? 50)));
        $pageToken = null;
        $items = [];

        $mimeFilter = "mimeType contains 'video/' or mimeType contains 'audio/'";

        do {
            $query = [
                'q' => "'{$folderId}' in parents and trashed = false and ({$mimeFilter})",
                'pageSize' => min(100, $max - count($items)),
                'fields' => 'nextPageToken, files(id, name, mimeType, webViewLink, webContentLink, thumbnailLink, createdTime, modifiedTime, size)',
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $r = $this->http->get('https://www.googleapis.com/drive/v3/files', [
                'headers' => ['Authorization' => 'Bearer ' . $token],
                'query' => $query,
            ]);
            $data = json_decode((string) $r->getBody(), true);
            foreach ($data['files'] ?? [] as $f) {
                $id = $f['id'];
                $link = $f['webContentLink'] ?? $f['webViewLink'] ?? ('https://drive.google.com/file/d/' . $id . '/view');
                $published = isset($f['createdTime']) ? new \DateTimeImmutable($f['createdTime']) : null;
                $items[] = new FeedItem(
                    id: 'gdrive:' . $id,
                    title: $f['name'] ?? $id,
                    link: $link,
                    description: null,
                    publishedAt: $published,
                    mediaUrl: $f['webContentLink'] ?? $link,
                    mediaType: $f['mimeType'] ?? 'application/octet-stream',
                    thumbnailUrl: $f['thumbnailLink'] ?? null,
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

    /**
     * @param  array<string, mixed>  $params
     */
    private function bearerToken(array $params): string
    {
        if (! empty($params['google_access_token'])) {
            return (string) $params['google_access_token'];
        }
        if ($this->config->googleDriveAccessToken !== null) {
            return $this->config->googleDriveAccessToken;
        }
        $path = $params['google_application_credentials'] ?? $this->config->googleApplicationCredentials;
        if ($path === null || $path === '') {
            throw new \RuntimeException('Google Drive: OAuth-Token, Service-Account oder GOOGLE_APPLICATION_CREDENTIALS setzen');
        }

        $g = new GoogleAccessToken($path);

        return $g->getToken();
    }
}
