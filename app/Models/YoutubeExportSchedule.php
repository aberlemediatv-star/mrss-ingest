<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YoutubeExportSchedule extends Model
{
    protected $fillable = [
        'user_id',
        'label',
        'form_payload',
        'recipient_email',
        'frequency',
        'hour_utc',
        'weekday',
        'enabled',
        'next_run_at',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'form_payload' => 'array',
            'enabled' => 'boolean',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
