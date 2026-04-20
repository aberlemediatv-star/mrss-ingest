<?php

declare(strict_types=1);

namespace MrssIngest;

final class Config
{
    public function __construct(
        public readonly ?string $youtubeApiKey,
        public readonly ?string $tmdbApiKey,
        public readonly string $tmdbLanguage,
        public readonly ?string $googleApplicationCredentials,
        public readonly ?string $googleDriveAccessToken,
        public readonly ?string $dropboxAccessToken,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(
            self::envString('YOUTUBE_API_KEY'),
            self::envString('TMDB_API_KEY'),
            getenv('TMDB_LANGUAGE') ?: 'de-DE',
            self::envString('GOOGLE_APPLICATION_CREDENTIALS'),
            self::envString('GOOGLE_DRIVE_ACCESS_TOKEN'),
            self::envString('DROPBOX_ACCESS_TOKEN'),
        );
    }

    private static function envString(string $key): ?string
    {
        $v = getenv($key);
        if ($v === false || $v === '') {
            return null;
        }

        return $v;
    }
}
