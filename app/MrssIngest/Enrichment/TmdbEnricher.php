<?php

declare(strict_types=1);

namespace MrssIngest\Enrichment;

use GuzzleHttp\Client;
use MrssIngest\Config;
use MrssIngest\Model\FeedItem;

/**
 * TMDB-Anreicherung: Multi-/Film-/Serien-Suche mit Jahr, Popularität und optional TMDB-Poster als Thumbnail.
 */
final class TmdbEnricher
{
    private const MATCH_POPULARITY = 'popularity';

    private const MATCH_FIRST = 'first';

    /** Kleine Pause zwischen API-Aufrufen (Rate-Limits). TMDB erlaubt ~40 req/s. */
    private const REQUEST_DELAY_MS = 20;

    /** Wird pro Enrich-Lauf hochgezählt (Monitoring). */
    public static int $lastHttpRequestCount = 0;

    public function __construct(
        private readonly Config $config,
        private readonly Client $http,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    private function httpGet(string $url, array $options): \Psr\Http\Message\ResponseInterface
    {
        self::$lastHttpRequestCount++;

        return $this->http->get($url, $options);
    }

    /**
     * @param  list<FeedItem>  $items
     * @param  array<string, mixed>  $feedQuery  Optionen aus Feed-Kanal oder Legacy-Query
     * @return list<FeedItem>
     */
    public function enrich(array $items, array $feedQuery = []): array
    {
        $key = $this->config->tmdbApiKey;
        if ($key === null || $key === '') {
            return $items;
        }

        $language = $this->resolveLanguage($feedQuery);
        $matchMode = $this->resolveMatchMode($feedQuery);
        $posterAsThumb = $this->resolvePosterThumbnail($feedQuery);

        self::$lastHttpRequestCount = 0;

        $cache = [];

        foreach ($items as $item) {
            $parsed = $this->parseTitleAndYear($item->title);
            $query = $parsed['query'];
            if ($query === '') {
                continue;
            }

            $year = $parsed['year'];
            $cacheKey = mb_strtolower($query).'|'.($year ?? '');

            if (array_key_exists($cacheKey, $cache)) {
                $tmdb = $cache[$cacheKey];
            } else {
                $hit = $this->findBestHit($query, $year, $language, $key, $matchMode);
                if ($hit === null) {
                    $cache[$cacheKey] = null;

                    continue;
                }

                $id = (int) ($hit['id'] ?? 0);
                if ($id <= 0) {
                    $cache[$cacheKey] = null;

                    continue;
                }

                $type = ($hit['media_type'] ?? 'movie') === 'tv' ? 'tv' : 'movie';
                $details = $this->fetchDetails($type, $id, $key, $language);
                $tmdb = $details !== null ? array_merge($hit, $details) : $hit;
                $cache[$cacheKey] = $tmdb;
            }

            if ($tmdb === null) {
                continue;
            }

            $item->tmdb = $tmdb;

            if ($posterAsThumb && ($item->thumbnailUrl === null || $item->thumbnailUrl === '')) {
                $poster = $item->tmdb['poster_path'] ?? null;
                if (is_string($poster) && $poster !== '') {
                    $item->thumbnailUrl = 'https://image.tmdb.org/t/p/w500'.$poster;
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $feedQuery
     */
    private function resolveLanguage(array $feedQuery): string
    {
        $o = $feedQuery['tmdb_language'] ?? null;
        if (is_string($o) && $o !== '') {
            return $o;
        }

        return $this->config->tmdbLanguage;
    }

    /**
     * @param  array<string, mixed>  $feedQuery
     */
    private function resolveMatchMode(array $feedQuery): string
    {
        $m = (string) ($feedQuery['tmdb_match'] ?? self::MATCH_POPULARITY);

        return $m === self::MATCH_FIRST ? self::MATCH_FIRST : self::MATCH_POPULARITY;
    }

    /**
     * @param  array<string, mixed>  $feedQuery
     */
    private function resolvePosterThumbnail(array $feedQuery): bool
    {
        if (! array_key_exists('tmdb_poster_thumbnail', $feedQuery)) {
            return true;
        }

        return filter_var($feedQuery['tmdb_poster_thumbnail'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{query: string, year: ?int}
     */
    private function parseTitleAndYear(string $title): array
    {
        $t = preg_replace('/\s*[\|\[\(].*$/', '', $title) ?? $title;
        $t = preg_replace('/\b(1080p|720p|4K|HDR|WEB-DL|BluRay|x264|x265|H\.?\s*264|H\.?\s*265)\b/i', '', $t) ?? $t;
        $t = preg_replace('/\bS\d{1,2}E\d{1,4}\b/i', '', $t) ?? $t;
        $t = preg_replace('/\b(Staffel|Season)\s*\d+\b/i', '', $t) ?? $t;
        $t = trim($t);

        $year = null;
        if (preg_match('/\((\d{4})\)\s*$/', $t, $m)) {
            $y = (int) $m[1];
            if ($y >= 1900 && $y <= 2100) {
                $year = $y;
                $t = trim(preg_replace('/\s*\(\d{4}\)\s*$/', '', $t) ?? $t);
            }
        } elseif (preg_match('/\b(19|20)\d{2}\b/', $t, $m2)) {
            $y = (int) $m2[0];
            if ($y >= 1900 && $y <= 2100) {
                $year = $y;
                $t = trim(preg_replace('/\b(19|20)\d{2}\b/', '', $t, 1) ?? $t);
            }
        }

        return ['query' => trim($t), 'year' => $year];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findBestHit(string $query, ?int $year, string $language, string $key, string $matchMode): ?array
    {
        $candidates = [];

        if ($year !== null) {
            $movies = $this->searchMovie($query, $year, $language, $key);
            foreach ($movies as $row) {
                $row['media_type'] = 'movie';
                $candidates[] = $row;
            }
            $this->sleepMicroDelay();
            $tvs = $this->searchTv($query, $year, $language, $key);
            foreach ($tvs as $row) {
                $row['media_type'] = 'tv';
                $candidates[] = $row;
            }
            $this->sleepMicroDelay();
        }

        if ($candidates === []) {
            $this->sleepMicroDelay();
            $candidates = $this->searchMulti($query, $language, $key);
        }

        if ($candidates === []) {
            return null;
        }

        $filtered = $this->filterMovieTv($candidates);
        if ($filtered === []) {
            return null;
        }

        if ($matchMode === self::MATCH_FIRST) {
            return $filtered[0];
        }

        return $this->pickByPopularity($filtered, $year);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function filterMovieTv(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $mt = $row['media_type'] ?? '';
            if ($mt === 'movie' || $mt === 'tv') {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    private function pickByPopularity(array $rows, ?int $year): ?array
    {
        $best = null;
        $bestScore = -1.0;

        foreach ($rows as $row) {
            $pop = (float) ($row['popularity'] ?? 0);
            $vote = (float) ($row['vote_average'] ?? 0);
            $score = $pop + $vote * 0.5;

            if ($year !== null) {
                $dateStr = (string) ($row['release_date'] ?? $row['first_air_date'] ?? '');
                if (preg_match('/^(\d{4})/', $dateStr, $m)) {
                    $y = (int) $m[1];
                    if ($y === $year) {
                        $score += 25.0;
                    } elseif (abs($y - $year) <= 1) {
                        $score += 8.0;
                    }
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $row;
            }
        }

        return $best;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchMovie(string $query, int $year, string $language, string $key): array
    {
        try {
            $r = $this->httpGet('https://api.themoviedb.org/3/search/movie', [
                'query' => [
                    'api_key' => $key,
                    'query' => $query,
                    'language' => $language,
                    'year' => $year,
                ],
            ]);
        } catch (\Throwable) {
            return [];
        }

        $data = json_decode((string) $r->getBody(), true);

        return is_array($data['results'] ?? null) ? $data['results'] : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchTv(string $query, int $year, string $language, string $key): array
    {
        try {
            $r = $this->httpGet('https://api.themoviedb.org/3/search/tv', [
                'query' => [
                    'api_key' => $key,
                    'query' => $query,
                    'language' => $language,
                    'first_air_date_year' => $year,
                ],
            ]);
        } catch (\Throwable) {
            return [];
        }

        $data = json_decode((string) $r->getBody(), true);

        return is_array($data['results'] ?? null) ? $data['results'] : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchMulti(string $query, string $language, string $key): array
    {
        try {
            $r = $this->httpGet('https://api.themoviedb.org/3/search/multi', [
                'query' => [
                    'api_key' => $key,
                    'query' => $query,
                    'language' => $language,
                ],
            ]);
        } catch (\Throwable) {
            return [];
        }

        $data = json_decode((string) $r->getBody(), true);
        $results = $data['results'] ?? [];

        return is_array($results) ? $results : [];
    }

    /** @return array<string, mixed>|null */
    private function fetchDetails(string $type, int $id, string $key, string $language): ?array
    {
        $path = $type === 'tv' ? 'tv' : 'movie';
        try {
            $r = $this->httpGet("https://api.themoviedb.org/3/{$path}/{$id}", [
                'query' => [
                    'api_key' => $key,
                    'language' => $language,
                    'append_to_response' => 'credits',
                ],
            ]);
        } catch (\Throwable) {
            return null;
        }

        $d = json_decode((string) $r->getBody(), true);
        if (! is_array($d)) {
            return null;
        }

        $credits = [];
        foreach (array_slice($d['credits']['crew'] ?? [], 0, 8) as $c) {
            if (($c['job'] ?? '') === 'Director' || ($c['department'] ?? '') === 'Directing') {
                $credits[] = ['role' => 'director', 'name' => (string) ($c['name'] ?? '')];
            }
        }
        foreach (array_slice($d['credits']['cast'] ?? [], 0, 5) as $c) {
            $credits[] = ['role' => 'actor', 'name' => (string) ($c['name'] ?? '')];
        }
        $d['credits'] = $credits;

        return $d;
    }

    private function sleepMicroDelay(): void
    {
        usleep(self::REQUEST_DELAY_MS * 1000);
    }
}
