<?php

namespace App\Services;

use App\Models\FeedChannel;
use App\Models\FtpDestination;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use MrssIngest\FeedGenerator;
use MrssIngest\Model\FeedItem;
use Throwable;

final class FtpDeliveryService
{
    public function __construct(
        private readonly FeedGenerator $feedGenerator,
        private readonly Client $http,
    ) {}

    /**
     * Upload MRSS feed, JSON manifest, thumbnails, and optionally direct media files for any
     * feed source (YouTube, Drive, GCS, Dropbox, Vimeo). Partner MRSS copies: waipu_feed.mrss,
     * rakuten_feed.mrss, joyn_feed.mrss. Thumbnails: any http(s) URL. Media file: streamed when mediaUrl is
     * a direct video/audio URL (Vimeo download, cloud file links); skipped for YouTube pages.
     *
     * @return array{uploaded: list<string>, skipped: list<string>, errors: list<string>, bytes_uploaded: int}
     */
    public function deliver(FeedChannel $channel, FtpDestination $destination): array
    {
        if (! $destination->is_active) {
            throw new \InvalidArgumentException('FTP destination is inactive.');
        }

        $disk = $this->disk($destination);
        $base = $this->remoteBasePath($destination, $channel->slug);

        $selfUrl = rtrim((string) config('app.url'), '/').'/feed/'.$channel->slug;
        $result = $this->feedGenerator->buildFromChannelWithItems($channel, $selfUrl);
        $xml = $result['xml'];
        $items = $result['items'];

        $uploaded = [];
        $skipped = [];
        $errors = [];
        $bytesUploaded = 0;

        $addBytes = function (string $payload) use (&$bytesUploaded): void {
            $bytesUploaded += strlen($payload);
        };

        $this->ensureDirectory($disk, $base);
        $this->ensureDirectory($disk, $base.'/items');
        $this->ensureDirectory($disk, $base.'/thumbnails');
        $this->ensureDirectory($disk, $base.'/media');

        $disk->put($base.'/feed.mrss', $xml);
        $uploaded[] = $base.'/feed.mrss';
        $addBytes($xml);

        foreach ($this->partnerFeedCopies($destination, $xml) as $filename => $content) {
            $disk->put($base.'/'.$filename, $content);
            $uploaded[] = $base.'/'.$filename;
            $addBytes($content);
        }

        $manifest = $this->buildManifest($destination, $channel, $selfUrl, $items);
        $manifestJson = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $disk->put($base.'/manifest.json', $manifestJson);
        $uploaded[] = $base.'/manifest.json';
        $addBytes($manifestJson);

        foreach ($items as $item) {
            $safe = $this->safeSegment($item->id);
            $itemPath = $base.'/items/'.$safe.'.json';
            try {
                $json = json_encode($this->itemToArray($item), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                $disk->put($itemPath, $json);
                $uploaded[] = $itemPath;
                $addBytes($json);
            } catch (Throwable $e) {
                $errors[] = $itemPath.': '.$e->getMessage();
            }

            if ($item->thumbnailUrl !== null && str_starts_with($item->thumbnailUrl, 'http')) {
                $thumbPath = $base.'/thumbnails/'.$safe.'.jpg';
                try {
                    $body = $this->http->get($item->thumbnailUrl, ['timeout' => 60])->getBody()->getContents();
                    if ($body !== '') {
                        $disk->put($thumbPath, $body);
                        $uploaded[] = $thumbPath;
                        $addBytes($body);
                    }
                } catch (GuzzleException|Throwable $e) {
                    $skipped[] = 'thumbnail '.$safe.': '.$e->getMessage();
                }
            }

            if ($this->shouldUploadMediaFile($item)) {
                $mediaName = $this->guessMediaFilename($item, $safe);
                $mediaPath = $base.'/media/'.$mediaName;
                try {
                    $streamed = $this->streamMediaToDisk($disk, $mediaPath, $item->mediaUrl);
                    $uploaded[] = $mediaPath;
                    $bytesUploaded += $streamed;
                } catch (GuzzleException|Throwable $e) {
                    $skipped[] = 'media '.$safe.': '.$e->getMessage();
                }
            }
        }

        return ['uploaded' => $uploaded, 'skipped' => $skipped, 'errors' => $errors, 'bytes_uploaded' => $bytesUploaded];
    }

    private function ensureDirectory(FilesystemAdapter $disk, string $path): void
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '') {
            return;
        }
        $parts = explode('/', $path);
        $carry = '';
        foreach ($parts as $part) {
            $carry = $carry === '' ? $part : $carry.'/'.$part;
            if (! $disk->directoryExists($carry)) {
                $disk->makeDirectory($carry);
            }
        }
    }

    private function disk(FtpDestination $destination): FilesystemAdapter
    {
        $driver = $this->effectiveDriver($destination);

        if (in_array($driver, FtpDestination::sftpFamilyDrivers(), true)) {
            return $this->buildSftpDisk($destination, $driver);
        }

        return $this->buildFtpDisk($destination, $driver);
    }

    /**
     * Alte Datensätze: driver=ftp + use_ssl → FTPS explizit.
     */
    private function effectiveDriver(FtpDestination $destination): string
    {
        $d = (string) $destination->driver;
        if ($d === FtpDestination::DRIVER_FTP && $destination->use_ssl) {
            return FtpDestination::DRIVER_FTPS_EXPLICIT;
        }

        return $d;
    }

    private function buildSftpDisk(FtpDestination $destination, string $driver): FilesystemAdapter
    {
        $root = $destination->root_path ?? '';
        $port = $destination->port ?? 22;

        $config = [
            'driver' => 'sftp',
            'host' => $destination->host,
            'username' => $destination->username,
            'password' => $driver === FtpDestination::DRIVER_SFTP_KEY
                ? ($destination->password ?: null)
                : $destination->password,
            'port' => $port,
            'root' => $root,
            'timeout' => $destination->timeout ?? 30,
            'useAgent' => (bool) $destination->use_ssh_agent,
        ];

        if ($driver === FtpDestination::DRIVER_SFTP_KEY) {
            $key = $destination->private_key;
            if ($key === null || trim((string) $key) === '') {
                throw new \InvalidArgumentException('SFTP mit SSH-Key: Privatkey fehlt.');
            }
            $config['privateKey'] = $key;
            if ($destination->passphrase !== null && $destination->passphrase !== '') {
                $config['passphrase'] = $destination->passphrase;
            }
        }

        if ($destination->host_fingerprint !== null && $destination->host_fingerprint !== '') {
            $config['hostFingerprint'] = $destination->host_fingerprint;
        }

        return Storage::build($config);
    }

    private function buildFtpDisk(FtpDestination $destination, string $driver): FilesystemAdapter
    {
        $root = $destination->root_path ?? '';
        $useSsl = match ($driver) {
            FtpDestination::DRIVER_FTPS_EXPLICIT, FtpDestination::DRIVER_FTPS_IMPLICIT => true,
            default => false,
        };

        $defaultPort = match ($driver) {
            FtpDestination::DRIVER_FTPS_IMPLICIT => 990,
            default => 21,
        };

        $port = $destination->port ?? $defaultPort;

        $config = [
            'driver' => 'ftp',
            'host' => $destination->host,
            'username' => $destination->username,
            'password' => $destination->password,
            'port' => $port,
            'root' => $root,
            'passive' => $destination->passive,
            'ssl' => $useSsl,
            'timeout' => $destination->timeout ?? 90,
            'utf8' => (bool) $destination->ftp_utf8,
        ];

        if ($destination->ignore_passive_address === true) {
            $config['ignorePassiveAddress'] = true;
        }

        return Storage::build($config);
    }

    private function remoteBasePath(FtpDestination $destination, string $slug): string
    {
        return $this->safeSegment($slug);
    }

    private function safeSegment(string $value): string
    {
        $s = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $value) ?? 'item';

        return trim($s, '._-') ?: 'item';
    }

    /**
     * Zusätzliche MRSS-Dateien mit festem Namen pro Plattform (Partner-Ingest).
     *
     * @return array<string, string> filename => xml
     */
    private function partnerFeedCopies(FtpDestination $destination, string $xml): array
    {
        return match ($destination->partner) {
            FtpDestination::PARTNER_WAIPU => ['waipu_feed.mrss' => $xml],
            FtpDestination::PARTNER_RAKUTEN => ['rakuten_feed.mrss' => $xml],
            FtpDestination::PARTNER_JOYN => ['joyn_feed.mrss' => $xml],
            default => [],
        };
    }

    /**
     * @param  list<FeedItem>  $items
     * @return array<string, mixed>
     */
    private function buildManifest(FtpDestination $destination, FeedChannel $channel, string $feedUrl, array $items): array
    {
        return [
            'partner' => $destination->partner,
            'channel' => $channel->name,
            'slug' => $channel->slug,
            'feed_url' => $feedUrl,
            'generated_at' => now()->toIso8601String(),
            'item_count' => count($items),
            'items' => array_map(fn (FeedItem $item) => $this->itemToArray($item), $items),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function itemToArray(FeedItem $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'link' => $item->link,
            'description' => $item->description,
            'published_at' => $item->publishedAt?->format(\DateTimeInterface::ATOM),
            'media_url' => $item->mediaUrl,
            'media_type' => $item->mediaType,
            'thumbnail_url' => $item->thumbnailUrl,
            'duration_seconds' => $item->durationSeconds,
        ];
    }

    /**
     * Direkte Video-/Audio-Datei laden (Vimeo-Download, Cloud-Direktlinks). YouTube-Watch-URLs überspringen.
     */
    private function shouldUploadMediaFile(FeedItem $item): bool
    {
        $u = (string) ($item->mediaUrl ?? '');
        if ($u === '' || ! str_starts_with($u, 'http')) {
            return false;
        }
        if (preg_match('#(youtube\.com/watch|youtu\.be/|youtube\.com/embed)#i', $u)) {
            return false;
        }
        $mt = strtolower((string) ($item->mediaType ?? ''));
        if (str_contains($mt, 'video') || str_contains($mt, 'audio')) {
            return true;
        }

        return (bool) preg_match('/\.(mp4|m4v|mov|webm|mkv|mp3|m4a|wav|aac)(\?|\#|$)/i', $u);
    }

    private function guessMediaFilename(FeedItem $item, string $safe): string
    {
        $mt = strtolower((string) ($item->mediaType ?? ''));
        if (str_contains($mt, 'video/mp4') || $mt === 'mp4') {
            return $safe.'.mp4';
        }
        if (str_contains($mt, 'video/webm')) {
            return $safe.'.webm';
        }
        if (str_contains($mt, 'audio/mpeg') || str_contains($mt, 'mp3')) {
            return $safe.'.mp3';
        }
        if (preg_match('/\.([a-z0-9]{2,4})(\?|\#|$)/i', (string) $item->mediaUrl, $m)) {
            $ext = strtolower($m[1]);
            if (strlen($ext) <= 4 && preg_match('/^[a-z0-9]+$/', $ext)) {
                return $safe.'.'.$ext;
            }
        }

        return $safe.'.bin';
    }

    private function streamMediaToDisk(FilesystemAdapter $disk, string $remotePath, string $url): int
    {
        $maxBytes = (int) config('mrss.ftp_media_max_bytes', 3_221_225_472);
        $response = $this->http->get($url, [
            'timeout' => 600,
            'stream' => true,
            'headers' => [
                'User-Agent' => 'MRSS-Ingest-FTP/1.0',
            ],
        ]);
        $body = $response->getBody();
        $temp = tmpfile();
        if ($temp === false) {
            throw new \RuntimeException('Could not create temp file for media');
        }
        $written = 0;
        while (! $body->eof()) {
            $chunk = $body->read(1024 * 1024);
            if ($chunk === '') {
                break;
            }
            $written += strlen($chunk);
            if ($written > $maxBytes) {
                fclose($temp);

                throw new \RuntimeException('Mediendatei überschreitet das Größenlimit ('.$maxBytes.' Bytes).');
            }
            fwrite($temp, $chunk);
        }
        rewind($temp);
        try {
            $disk->writeStream($remotePath, $temp);
        } finally {
            if (is_resource($temp)) {
                fclose($temp);
            }
        }

        return $written;
    }
}
