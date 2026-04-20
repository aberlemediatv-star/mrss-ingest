<?php

namespace App\Http\Controllers;

use App\Models\FeedChannel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use MrssIngest\FeedGenerator;

class FeedController extends Controller
{
    public function bySlug(Request $request, string $slug, FeedGenerator $generator): Response
    {
        $channel = FeedChannel::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with('credentialAccount')
            ->firstOrFail();

        $selfUrl = $request->url();
        $ttl = (int) config('mrss.feed_cache_ttl', 0);

        if ($ttl > 0) {
            $bust = (string) Cache::get('mrss:feed:bust:'.$channel->id, '0');
            $cacheKey = 'mrss:feed:xml:'.$channel->id.':'.$bust.':'.sha1($selfUrl);
            $xml = Cache::remember($cacheKey, $ttl, fn () => $generator->buildFromChannel($channel, $selfUrl));
        } else {
            $xml = $generator->buildFromChannel($channel, $selfUrl);
        }

        return response($xml, 200, [
            'Content-Type' => $generator->contentTypeForChannel($channel),
        ]);
    }

    private const LEGACY_ALLOWED_PARAMS = [
        'source', 'format', 'title', 'description', 'tmdb', 'enrich',
        'channel_id', 'handle', 'username', 'folder_id', 'bucket', 'prefix',
        'path', 'base_url', 'max', 'vimeo_user', 'album_id',
        'region', 'presign_seconds',
        'tmdb_language', 'tmdb_match', 'tmdb_poster_thumbnail',
    ];

    public function legacy(Request $request, FeedGenerator $generator): Response
    {
        if (! $request->filled('source')) {
            abort(400, 'Parameter source is required (youtube, drive, gcs, dropbox, vimeo, s3, …).');
        }

        $query = array_intersect_key(
            $request->query(),
            array_flip(self::LEGACY_ALLOWED_PARAMS),
        );

        $selfUrl = $request->url().($request->getQueryString() ? '?'.$request->getQueryString() : '');
        $ttl = (int) config('mrss.feed_cache_ttl', 0);

        if ($ttl > 0) {
            $cacheKey = 'mrss:feed:legacy:'.sha1($selfUrl);
            $xml = Cache::remember($cacheKey, $ttl, fn () => $generator->buildFromQuery($query, $selfUrl));
        } else {
            $xml = $generator->buildFromQuery($query, $selfUrl);
        }

        return response($xml, 200, [
            'Content-Type' => $generator->contentTypeForQuery($query),
        ]);
    }
}
