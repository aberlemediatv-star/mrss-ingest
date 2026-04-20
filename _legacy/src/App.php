<?php

declare(strict_types=1);

namespace MrssIngest;

use GuzzleHttp\Client;
use MrssIngest\Enrichment\TmdbEnricher;
use MrssIngest\Feed\FeedFormatterFactory;
use MrssIngest\Source\SourceFactory;

final class App
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    public function run(array $query): string
    {
        $sourceName = $query['source'] ?? '';
        if ($sourceName === '') {
            throw new \InvalidArgumentException('Missing source (youtube, drive, gcs, dropbox)');
        }

        $factory = new SourceFactory($this->config, $this->http);
        $source = $factory->create($sourceName);

        $params = $this->collectParams($query);
        $items = $source->fetchItems($params);

        $enrich = ($query['tmdb'] ?? '1') !== '0' && ($query['enrich'] ?? '') !== '0';
        if ($enrich) {
            $enricher = new TmdbEnricher($this->config, $this->http);
            $items = $enricher->enrich($items);
        }

        $format = (string) ($query['format'] ?? 'mrss');
        $formatter = (new FeedFormatterFactory())->create($format);

        $title = (string) ($query['title'] ?? $source->defaultFeedTitle($params));
        $selfUrl = $this->selfUrl($query);
        $desc = (string) ($query['description'] ?? $title);

        return $formatter->format($title, $selfUrl, $desc, $items);
    }

    public function contentType(array $query): string
    {
        $format = (string) ($query['format'] ?? 'mrss');

        return (new FeedFormatterFactory())->create($format)->contentType();
    }

    private function collectParams(array $query): array
    {
        $params = [];
        foreach (['channel_id', 'handle', 'username', 'folder_id', 'bucket', 'prefix', 'path', 'base_url', 'max'] as $k) {
            if (isset($query[$k]) && $query[$k] !== '') {
                $params[$k] = $query[$k];
            }
        }

        return $params;
    }

    private function selfUrl(array $query): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        return $scheme . '://' . $host . strtok($uri, '?');
    }
}
