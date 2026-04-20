<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'notes',
        'brand_logo_path',
        'brand_primary_color',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function feedChannelGroups(): HasMany
    {
        return $this->hasMany(FeedChannelGroup::class);
    }

    public function feedChannels(): HasMany
    {
        return $this->hasMany(FeedChannel::class);
    }

    public function credentialAccounts(): HasMany
    {
        return $this->hasMany(CredentialAccount::class);
    }

    public function ftpDestinations(): HasMany
    {
        return $this->hasMany(FtpDestination::class);
    }
}
