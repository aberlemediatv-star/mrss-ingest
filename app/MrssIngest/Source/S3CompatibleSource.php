<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use Aws\S3\S3Client;
use MrssIngest\Config;
use MrssIngest\Model\FeedItem;

/**
 * S3-kompatible Objektspeicher: AWS S3, Cloudflare R2, MinIO, Wasabi, Backblaze B2 (S3), etc.
 *
 * Params:
 * - bucket (required)
 * - prefix (optional)
 * - region (default us-east-1; bei R2 oft "auto")
 * - endpoint (optional, z. B. https://xxx.r2.cloudflarestorage.com oder MinIO-URL)
 * - path_style (optional "1"/"true" für path-style URLs)
 * - aws_access_key_id, aws_secret_access_key (optional wenn MRSS_AWS_* / AWS_* in .env)
 * - base_url (optional CDN- oder öffentliche Basis-URL statt S3-URL)
 * - presign_seconds (optional) Presigned-GET für private Buckets (z. B. 604800)
 */
final class S3CompatibleSource implements SourceInterface
{
    private const VIDEO_EXT = ['mp4', 'webm', 'mkv', 'mov', 'm4v', 'avi', 'mp3', 'm4a', 'wav', 'aac', 'ogg'];

    public function __construct(
        private readonly Config $config,
    ) {}

    public function defaultFeedTitle(array $params): string
    {
        return 'S3: '.($params['bucket'] ?? '');
    }

    public function fetchItems(array $params): array
    {
        $bucket = $params['bucket'] ?? null;
        if ($bucket === null || $bucket === '') {
            throw new \InvalidArgumentException('bucket is required');
        }

        $key = $params['aws_access_key_id'] ?? $this->config->awsAccessKeyId;
        $secret = $params['aws_secret_access_key'] ?? $this->config->awsSecretAccessKey;
        if ($key === null || $key === '' || $secret === null || $secret === '') {
            throw new \RuntimeException('S3: aws_access_key_id / aws_secret_access_key setzen oder MRSS_AWS_ACCESS_KEY_ID / MRSS_AWS_SECRET_ACCESS_KEY in .env');
        }

        $region = (string) ($params['region'] ?? 'us-east-1');
        $endpoint = isset($params['endpoint']) && $params['endpoint'] !== '' ? (string) $params['endpoint'] : null;
        $pathStyle = filter_var($params['path_style'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $clientConfig = [
            'version' => '2006-03-01',
            'region' => $region,
            'credentials' => [
                'key' => $key,
                'secret' => $secret,
            ],
        ];

        if ($endpoint !== null) {
            $clientConfig['endpoint'] = $endpoint;
            $clientConfig['use_path_style_endpoint'] = $pathStyle;
        }

        $client = new S3Client($clientConfig);

        $prefix = (string) ($params['prefix'] ?? '');
        $max = min(1000, max(1, (int) ($params['max'] ?? 100)));
        $presignSeconds = isset($params['presign_seconds']) ? max(60, (int) $params['presign_seconds']) : null;

        $items = [];
        $token = null;

        do {
            $args = [
                'Bucket' => $bucket,
                'Prefix' => $prefix,
                'MaxKeys' => min(1000, $max - count($items)),
            ];
            if ($token !== null) {
                $args['ContinuationToken'] = $token;
            }

            $result = $client->listObjectsV2($args);
            foreach ($result['Contents'] ?? [] as $obj) {
                $keyName = $obj['Key'] ?? '';
                if ($keyName === '' || str_ends_with($keyName, '/')) {
                    continue;
                }
                if (! $this->isMediaKey($keyName, $obj)) {
                    continue;
                }

                $url = $this->buildMediaUrl($client, $bucket, $keyName, $params, $presignSeconds);
                $updated = isset($obj['LastModified']) && $obj['LastModified'] instanceof \DateTimeInterface
                    ? \DateTimeImmutable::createFromInterface($obj['LastModified'])
                    : null;

                $items[] = new FeedItem(
                    id: 's3:'.$bucket.':'.$keyName,
                    title: basename($keyName),
                    link: $url,
                    description: null,
                    publishedAt: $updated,
                    mediaUrl: $url,
                    mediaType: $this->mimeFromName($keyName),
                    thumbnailUrl: null,
                    durationSeconds: null,
                );

                if (count($items) >= $max) {
                    break 2;
                }
            }

            $token = ($result['IsTruncated'] ?? false) ? ($result['NextContinuationToken'] ?? null) : null;
        } while ($token !== null && count($items) < $max);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $obj
     */
    private function isMediaKey(string $key, array $obj): bool
    {
        $ct = $obj['ContentType'] ?? '';
        if (is_string($ct) && (str_starts_with($ct, 'video/') || str_starts_with($ct, 'audio/'))) {
            return true;
        }
        $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));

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

    /**
     * @param  array<string, mixed>  $params
     */
    private function buildMediaUrl(S3Client $client, string $bucket, string $key, array $params, ?int $presignSeconds): string
    {
        $base = $params['base_url'] ?? null;
        if (is_string($base) && $base !== '') {
            return rtrim($base, '/').'/'.ltrim($key, '/');
        }

        if ($presignSeconds !== null) {
            $cmd = $client->getCommand('GetObject', [
                'Bucket' => $bucket,
                'Key' => $key,
            ]);

            return (string) $client->createPresignedRequest($cmd, "+{$presignSeconds} seconds")->getUri();
        }

        return $client->getObjectUrl($bucket, $key);
    }
}
