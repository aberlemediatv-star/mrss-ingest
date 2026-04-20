<?php

declare(strict_types=1);

namespace MrssIngest;

use App\Models\FeedChannel;
use App\Services\CredentialMergeService;
use GuzzleHttp\Client;
use MrssIngest\Enrichment\TmdbEnricher;
use MrssIngest\Feed\FeedFormatterFactory;
use MrssIngest\Model\FeedItem;
use MrssIngest\Source\SourceFactory;

final class FeedGenerator
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
        private readonly CredentialMergeService $credentialMerge,
    ) {}

    public function buildFromQuery(array $query, string $selfUrl): string
    {
        return $this->run($query, $selfUrl);
    }

    public function buildFromChannel(FeedChannel $channel, string $selfUrl): string
    {
        $query = $this->queryFromChannel($channel);

        return $this->run($query, $selfUrl);
    }

    /**
     * @return list<FeedItem>
     */
    public function fetchItemsForChannel(FeedChannel $channel): array
    {
        $query = $this->queryFromChannel($channel);

        return $this->fetchItemsForQuery($query);
    }

    /**
     * @return array{xml: string, items: list<FeedItem>}
     */
    public function buildFromChannelWithItems(FeedChannel $channel, string $selfUrl): array
    {
        $query = $this->queryFromChannel($channel);

        $sourceName = $query['source'] ?? '';
        if ($sourceName === '') {
            throw new \InvalidArgumentException('Missing source');
        }

        $factory = new SourceFactory($this->config, $this->http);
        $source = $factory->create($sourceName);
        $params = $this->collectParams($query);
        $items = $this->fetchAndEnrich($source, $params, $query);

        $format = (string) ($query['format'] ?? 'mrss');
        $formatter = (new FeedFormatterFactory)->create($format);

        $title = (string) ($query['title'] ?? $source->defaultFeedTitle($params));
        $desc = (string) ($query['description'] ?? $title);

        return [
            'xml' => $formatter->format($title, $selfUrl, $desc, $items),
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queryFromChannel(FeedChannel $channel): array
    {
        if (! $channel->is_active) {
            throw new \InvalidArgumentException('Feed channel is inactive');
        }

        $params = $channel->source_params ?? [];
        $params['max'] = $channel->max_items;

        $query = [
            'source' => $channel->source_type,
            'format' => $channel->format,
            'title' => $channel->title_override ?: $channel->name,
            'description' => $channel->description_override,
            'tmdb' => $channel->tmdb_enabled ? '1' : '0',
            'tmdb_language' => $channel->tmdb_language,
            'tmdb_match' => $channel->tmdb_match ?? 'popularity',
            'tmdb_poster_thumbnail' => $channel->tmdb_poster_thumbnail ?? true,
        ];

        foreach (['channel_id', 'handle', 'username', 'folder_id', 'bucket', 'prefix', 'path', 'base_url', 'vimeo_user', 'album_id', 'vimeo_access_token', 'region', 'endpoint', 'path_style', 'aws_access_key_id', 'aws_secret_access_key', 'presign_seconds'] as $k) {
            if (isset($params[$k]) && $params[$k] !== '' && $params[$k] !== null) {
                $query[$k] = $params[$k];
            }
        }
        $query['max'] = $channel->max_items;

        if ($channel->credential_account_id !== null) {
            $account = $channel->credentialAccount;
            if ($account !== null) {
                $query = $this->credentialMerge->merge($account, $query);
            }
        }

        return $query;
    }

    public function contentTypeForQuery(array $query): string
    {
        $format = (string) ($query['format'] ?? 'mrss');

        return (new FeedFormatterFactory)->create($format)->contentType();
    }

    public function contentTypeForChannel(FeedChannel $channel): string
    {
        return (new FeedFormatterFactory)->create($channel->format)->contentType();
    }

    private function run(array $query, string $selfUrl): string
    {
        $sourceName = $query['source'] ?? '';
        if ($sourceName === '') {
            throw new \InvalidArgumentException('Missing source (youtube, drive, gcs, dropbox, vimeo, s3, …)');
        }

        $factory = new SourceFactory($this->config, $this->http);
        $source = $factory->create($sourceName);
        $params = $this->collectParams($query);
        $items = $this->fetchAndEnrich($source, $params, $query);

        $format = (string) ($query['format'] ?? 'mrss');
        $formatter = (new FeedFormatterFactory)->create($format);

        $title = (string) ($query['title'] ?? $source->defaultFeedTitle($params));
        $desc = (string) ($query['description'] ?? $title);

        return $formatter->format($title, $selfUrl, $desc, $items);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<FeedItem>
     */
    private function fetchItemsForQuery(array $query): array
    {
        $sourceName = $query['source'] ?? '';
        if ($sourceName === '') {
            throw new \InvalidArgumentException('Missing source (youtube, drive, gcs, dropbox, vimeo, s3, …)');
        }

        $factory = new SourceFactory($this->config, $this->http);
        $source = $factory->create($sourceName);
        $params = $this->collectParams($query);

        return $this->fetchAndEnrich($source, $params, $query);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $query
     * @return list<FeedItem>
     */
    private function fetchAndEnrich(Source\SourceInterface $source, array $params, array $query): array
    {
        $items = $source->fetchItems($params);

        $enrich = ($query['tmdb'] ?? '1') !== '0' && ($query['enrich'] ?? '') !== '0';
        if ($enrich) {
            $enricher = new TmdbEnricher($this->config, $this->http);
            $items = $enricher->enrich($items, $query);
        }

        return $items;
    }

    private function collectParams(array $query): array
    {
        $params = [];
        foreach ([
            'channel_id', 'handle', 'username', 'folder_id', 'bucket', 'prefix', 'path', 'base_url', 'max',
            'google_access_token', 'google_application_credentials', 'youtube_api_key', 'dropbox_access_token',
            'vimeo_access_token', 'vimeo_user', 'album_id',
            'region', 'endpoint', 'path_style', 'aws_access_key_id', 'aws_secret_access_key', 'presign_seconds',
        ] as $k) {
            if (isset($query[$k]) && $query[$k] !== '' && $query[$k] !== null) {
                $params[$k] = $query[$k];
            }
        }

        return $params;
    }
}
