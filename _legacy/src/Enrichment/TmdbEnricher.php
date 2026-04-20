<?php

declare(strict_types=1);

namespace MrssIngest\Enrichment;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Model\FeedItem;

/**
 * Enriches feed items with TMDB multi search (movie + TV).
 */
final class TmdbEnricher
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {
    }

    /**
     * @param list<FeedItem> $items
     * @return list<FeedItem>
     */
    public function enrich(array $items): array
    {
        $key = $this->config->tmdbApiKey;
        if ($key === null) {
            return $items;
        }

        foreach ($items as $item) {
            $query = $this->cleanTitle($item->title);
            if ($query === '') {
                continue;
            }

            $r = $this->http->get('https://api.themoviedb.org/3/search/multi', [
                'query' => [
                    'api_key' => $key,
                    'query' => $query,
                    'language' => $this->config->tmdbLanguage,
                ],
            ]);
            $data = json_decode((string) $r->getBody(), true);
            $results = $data['results'] ?? [];
            $hit = null;
            foreach ($results as $row) {
                $mt = $row['media_type'] ?? '';
                if ($mt === 'movie' || $mt === 'tv') {
                    $hit = $row;
                    break;
                }
            }
            if ($hit === null && $results !== []) {
                $hit = $results[0];
            }
            if ($hit === null) {
                continue;
            }

            $id = (int) ($hit['id'] ?? 0);
            $type = ($hit['media_type'] ?? 'movie') === 'tv' ? 'tv' : 'movie';
            $details = $this->fetchDetails($type, $id, $key);
            if ($details === null) {
                $item->tmdb = $hit;
            } else {
                $item->tmdb = array_merge($hit, $details);
            }
        }

        return $items;
    }

    /** @return array<string, mixed>|null */
    private function fetchDetails(string $type, int $id, string $key): ?array
    {
        $path = $type === 'tv' ? 'tv' : 'movie';
        try {
            $r = $this->http->get("https://api.themoviedb.org/3/{$path}/{$id}", [
                'query' => [
                    'api_key' => $key,
                    'language' => $this->config->tmdbLanguage,
                    'append_to_response' => 'credits',
                ],
            ]);
        } catch (\Throwable) {
            return null;
        }

        $d = json_decode((string) $r->getBody(), true);
        if (!is_array($d)) {
            return null;
        }

        $credits = [];
        foreach (array_slice($d['credits']['crew'] ?? [], 0, 5) as $c) {
            if (($c['job'] ?? '') === 'Director' || ($c['department'] ?? '') === 'Directing') {
                $credits[] = ['role' => 'director', 'name' => (string) ($c['name'] ?? '')];
            }
        }
        foreach (array_slice($d['credits']['cast'] ?? [], 0, 3) as $c) {
            $credits[] = ['role' => 'actor', 'name' => (string) ($c['name'] ?? '')];
        }
        $d['credits'] = $credits;

        return $d;
    }

    private function cleanTitle(string $title): string
    {
        $t = preg_replace('/\s*[\|\[\(].*$/', '', $title) ?? $title;
        $t = preg_replace('/\b(1080p|720p|4K|HDR|WEB-DL|BluRay|x264|x265)\b/i', '', $t) ?? $t;

        return trim($t);
    }
}
