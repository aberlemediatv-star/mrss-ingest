<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CredentialAccount extends Model
{
    use BelongsToTenant;

    public const PROVIDER_GOOGLE_OAUTH = 'google_oauth';

    public const PROVIDER_VIMEO_OAUTH = 'vimeo_oauth';

    public const PROVIDER_DROPBOX_OAUTH = 'dropbox_oauth';

    public const PROVIDER_YOUTUBE_API_KEY = 'youtube_api_key';

    public const PROVIDER_GOOGLE_SERVICE_ACCOUNT = 'google_service_account';

    /** @return array<string, string> */
    public static function providerLabels(): array
    {
        return [
            self::PROVIDER_GOOGLE_OAUTH => 'Google (OAuth, Drive/GCS)',
            self::PROVIDER_VIMEO_OAUTH => 'Vimeo (OAuth / Access Token)',
            self::PROVIDER_DROPBOX_OAUTH => 'Dropbox (OAuth)',
            self::PROVIDER_YOUTUBE_API_KEY => 'YouTube (API-Key)',
            self::PROVIDER_GOOGLE_SERVICE_ACCOUNT => 'Google (Service Account JSON-Pfad)',
        ];
    }

    protected $fillable = [
        'customer_id',
        'name',
        'provider',
        'credentials',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function feedChannels(): HasMany
    {
        return $this->hasMany(FeedChannel::class);
    }

    protected static function booted(): void
    {
        static::saved(function (self $account): void {
            foreach ($account->feedChannels()->cursor() as $channel) {
                FeedChannel::bustPublicFeedCache($channel);
            }
        });
    }
}
