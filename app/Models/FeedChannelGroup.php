<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class FeedChannelGroup extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'customer_id',
        'name',
        'slug',
        'notes',
    ];

    protected function casts(): array
    {
        return [];
    }

    protected static function booted(): void
    {
        static::saving(function (self $group): void {
            if ($group->customer_id === null || $group->slug === null || $group->slug === '') {
                return;
            }

            $query = static::query()
                ->where('customer_id', $group->customer_id)
                ->where('slug', $group->slug);

            if ($group->exists) {
                $query->whereKeyNot($group->getKey());
            }

            if ($query->exists()) {
                throw ValidationException::withMessages([
                    'slug' => 'Dieser Slug ist für diesen Kunden bereits vergeben.',
                ]);
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function feedChannels(): HasMany
    {
        return $this->hasMany(FeedChannel::class);
    }
}
