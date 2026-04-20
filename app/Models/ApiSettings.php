<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

class ApiSettings extends Model
{
    public const CACHE_KEY_CONFIG_OVERLAY = 'api_settings.config_overlay';

    protected $fillable = [
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
        ];
    }

    public static function singleton(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            ['payload' => []],
        );
    }

    /**
     * @return array<string, string>
     */
    public static function configKeyMap(): array
    {
        return [
            'youtube_api_key' => 'mrss.youtube_api_key',
            'tmdb_api_key' => 'mrss.tmdb_api_key',
            'tmdb_language' => 'mrss.tmdb_language',
            'google_application_credentials' => 'mrss.google_application_credentials',
            'google_drive_access_token' => 'mrss.google_drive_access_token',
            'dropbox_access_token' => 'mrss.dropbox_access_token',
            'vimeo_access_token' => 'mrss.vimeo_access_token',
            'google_client_id' => 'services.google.client_id',
            'google_client_secret' => 'services.google.client_secret',
            'google_login_redirect_uri' => 'services.google.redirect',
            'google_api_redirect_uri' => 'services.google.redirect_api',
            'google_allowed_domain' => 'services.google.allowed_domain',
            'vimeo_client_id' => 'services.vimeo.client_id',
            'vimeo_client_secret' => 'services.vimeo.client_secret',
            'vimeo_redirect_uri' => 'services.vimeo.redirect',
            'dropbox_oauth_client_id' => 'services.dropbox.client_id',
            'dropbox_oauth_client_secret' => 'services.dropbox.client_secret',
            'dropbox_oauth_redirect_uri' => 'services.dropbox.redirect',
        ];
    }

    public static function applyToConfig(): void
    {
        /** @var array<string, string> $overlay */
        $overlay = Cache::get(static::CACHE_KEY_CONFIG_OVERLAY);
        if ($overlay === null) {
            $overlay = static::buildConfigOverlayFromDatabase();
            Cache::forever(static::CACHE_KEY_CONFIG_OVERLAY, $overlay);
        }

        foreach ($overlay as $configKey => $value) {
            Config::set($configKey, $value);
        }
    }

    /**
     * @return array<string, string>
     */
    private static function buildConfigOverlayFromDatabase(): array
    {
        $row = static::query()->find(1);
        if ($row === null || ! is_array($row->payload)) {
            return [];
        }

        $out = [];
        foreach ($row->payload as $formKey => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }
            $configKey = static::configKeyMap()[$formKey] ?? null;
            if ($configKey !== null) {
                $out[$configKey] = $value;
            }
        }

        return $out;
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            Cache::forget(static::CACHE_KEY_CONFIG_OVERLAY);
        });

        static::deleted(function (): void {
            Cache::forget(static::CACHE_KEY_CONFIG_OVERLAY);
        });
    }

    /**
     * Aktuelle Konfiguration (inkl. .env) für Formular-Vorbefüllung.
     *
     * @return array<string, string>
     */
    public static function defaultsFromConfig(): array
    {
        $out = [];
        foreach (array_keys(static::configKeyMap()) as $formKey) {
            $configKey = static::configKeyMap()[$formKey];
            $v = config($configKey);
            $out[$formKey] = is_scalar($v) ? (string) $v : '';
        }

        return $out;
    }
}
