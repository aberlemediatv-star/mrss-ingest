<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class YoutubeExportColumnDefinitions
{
    /** @var array<string, string> */
    public const LABELS = [
        'video_id' => 'Video-ID',
        'title' => 'Titel',
        'description' => 'Beschreibung',
        'published_at' => 'Veröffentlicht (UTC)',
        'duration_iso' => 'Dauer (ISO 8601)',
        'duration_seconds' => 'Dauer (Sekunden)',
        'url' => 'URL',
        'thumbnail_url' => 'Vorschaubild-URL',
        'channel_id' => 'Kanal-ID',
        'channel_title' => 'Kanalname',
        'view_count' => 'Aufrufe',
        'like_count' => 'Likes',
        'comment_count' => 'Kommentare',
        'tags' => 'Tags (|)',
        'category_id' => 'Kategorie-ID',
        'definition' => 'hd/sd',
        'dimension' => '2d/3d',
        'caption' => 'Untertitel',
        'licensed_content' => 'Lizenziert',
        'live_broadcast_content' => 'Live/VOD',
        'default_language' => 'Sprache (default)',
        'default_audio_language' => 'Audio-Sprache',
        'embeddable' => 'Einbettbar',
        'privacy_status' => 'Sichtbarkeit',
        'license' => 'Lizenz (API)',
    ];

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $params
     */
    public static function filenameBase(array $rows, array $params): string
    {
        $first = $rows[0] ?? null;
        if (is_array($first) && isset($first['channel_title']) && is_string($first['channel_title']) && $first['channel_title'] !== '') {
            $s = Str::slug($first['channel_title']);

            return $s !== '' ? $s : 'youtube-export';
        }
        if (isset($params['playlist_id'])) {
            return 'playlist-'.preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $params['playlist_id']);
        }
        if (isset($params['channel_id'])) {
            return 'channel-'.preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $params['channel_id']);
        }

        return 'youtube-export';
    }
}
