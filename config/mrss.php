<?php

return [
    /**
     * Seconds to cache generated feed XML per channel + request URL. Set to 0 to disable.
     * Reduces load on YouTube/TMDB/Vimeo/Dropbox APIs for high-traffic feed URLs.
     */
    'feed_cache_ttl' => (int) env('MRSS_FEED_CACHE_TTL', 120),

    /** Pro Kanal mit „Zeitplan“: Artisan schedule dispatchiert Refresh-Jobs (Queue erforderlich). */
    'schedule_refresh_enabled' => (bool) env('MRSS_SCHEDULE_REFRESH_ENABLED', true),

    /** E-Mail bei Fehlern aus Queue-Jobs (Feed-Refresh, FTP-Lieferung). */
    'alert_mail' => env('MRSS_ALERT_MAIL'),

    /** Optional: POST JSON { operation, target, message } bei Fehlern. */
    'alert_webhook_url' => env('MRSS_ALERT_WEBHOOK_URL'),

    /** Kommagetrennte IPs für /admin (leer = alle). Beispiel: 203.0.113.1,10.0.0.0/8 */
    'admin_ip_allowlist' => env('MRSS_ADMIN_IP_ALLOWLIST', ''),

    /** Kommagetrennte IPs für öffentliche Feed-URLs (leer = alle). */
    'feed_ip_allowlist' => env('MRSS_FEED_IP_ALLOWLIST', ''),

    /** Max. Requests pro Minute pro IP für /feed/{slug} */
    'feed_rate_limit_per_minute' => (int) env('MRSS_FEED_RATE_LIMIT_PER_MINUTE', 120),

    /** Max. Requests pro Minute pro IP für /feed/legacy */
    'feed_legacy_rate_limit_per_minute' => (int) env('MRSS_FEED_LEGACY_RATE_LIMIT_PER_MINUTE', 30),

    /** Max. Bytes für optionalen Medien-Download beim FTP-Export (Vimeo/Cloud-Direktlinks). Standard ~3 GB. */
    'ftp_media_max_bytes' => (int) env('MRSS_FTP_MEDIA_MAX_BYTES', 3_221_225_472),

    'youtube_api_key' => env('YOUTUBE_API_KEY'),
    'tmdb_api_key' => env('TMDB_API_KEY'),
    'tmdb_language' => env('TMDB_LANGUAGE', 'de-DE'),
    'google_application_credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
    'google_drive_access_token' => env('GOOGLE_DRIVE_ACCESS_TOKEN'),
    'dropbox_access_token' => env('DROPBOX_ACCESS_TOKEN'),
    'vimeo_access_token' => env('VIMEO_ACCESS_TOKEN'),

    /** S3-kompatible Quellen (optional; alternativ pro Feed in source_params) */
    'aws_access_key_id' => env('MRSS_AWS_ACCESS_KEY_ID') ?: env('AWS_ACCESS_KEY_ID'),
    'aws_secret_access_key' => env('MRSS_AWS_SECRET_ACCESS_KEY') ?: env('AWS_SECRET_ACCESS_KEY'),
];
