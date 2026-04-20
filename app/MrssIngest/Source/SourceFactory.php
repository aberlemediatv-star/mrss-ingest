<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use GuzzleHttp\Client;
use MrssIngest\Config;

final class SourceFactory
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    public function create(string $source): SourceInterface
    {
        return match (strtolower($source)) {
            'youtube', 'yt' => new YoutubeSource($this->config, $this->http),
            'drive', 'gdrive', 'google_drive' => new GoogleDriveSource($this->config, $this->http),
            'gcs', 'google_cloud_storage', 'storage' => new GoogleCloudStorageSource($this->config, $this->http),
            'dropbox', 'dbx' => new DropboxSource($this->config, $this->http),
            'vimeo' => new VimeoSource($this->config, $this->http),
            's3', 'aws', 'r2', 'minio', 'wasabi', 'b2', 's3_compatible' => new S3CompatibleSource($this->config),
            default => throw new \InvalidArgumentException('Unknown source: ' . $source),
        };
    }
}
