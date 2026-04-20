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
        public readonly ?string $vimeoAccessToken,
        public readonly ?string $awsAccessKeyId,
        public readonly ?string $awsSecretAccessKey,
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
            self::envString('VIMEO_ACCESS_TOKEN'),
            self::envString('MRSS_AWS_ACCESS_KEY_ID') ?: self::envString('AWS_ACCESS_KEY_ID'),
            self::envString('MRSS_AWS_SECRET_ACCESS_KEY') ?: self::envString('AWS_SECRET_ACCESS_KEY'),
        );
    }

    public static function fromLaravelConfig(): self
    {
        return new self(
            config('mrss.youtube_api_key'),
            config('mrss.tmdb_api_key'),
            (string) config('mrss.tmdb_language'),
            config('mrss.google_application_credentials'),
            config('mrss.google_drive_access_token'),
            config('mrss.dropbox_access_token'),
            config('mrss.vimeo_access_token'),
            config('mrss.aws_access_key_id'),
            config('mrss.aws_secret_access_key'),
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
