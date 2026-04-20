<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class FeedChannel extends Model
{
    use BelongsToTenant;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source_params' => [],
        'format' => 'mrss',
        'max_items' => 25,
        'tmdb_enabled' => true,
        'tmdb_match' => 'popularity',
        'tmdb_poster_thumbnail' => true,
        'is_active' => true,
    ];

    protected $fillable = [
        'customer_id',
        'feed_channel_group_id',
        'credential_account_id',
        'slug',
        'name',
        'source_type',
        'source_params',
        'format',
        'tmdb_enabled',
        'tmdb_language',
        'tmdb_match',
        'tmdb_poster_thumbnail',
        'title_override',
        'description_override',
        'max_items',
        'is_active',
        'schedule_enabled',
    ];

    protected function casts(): array
    {
        return [
            'source_params' => 'array',
            'tmdb_enabled' => 'boolean',
            'tmdb_poster_thumbnail' => 'boolean',
            'is_active' => 'boolean',
            'schedule_enabled' => 'boolean',
            'max_items' => 'integer',
            'last_refresh_at' => 'datetime',
            'last_ftp_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(FeedChannelGroup::class, 'feed_channel_group_id');
    }

    public function credentialAccount(): BelongsTo
    {
        return $this->belongsTo(CredentialAccount::class);
    }

    public static function bustPublicFeedCache(self $channel): void
    {
        Cache::put('mrss:feed:bust:'.$channel->id, (string) microtime(true));
    }

    protected static function booted(): void
    {
        static::saved(function (self $channel): void {
            static::bustPublicFeedCache($channel);
        });
    }
}
