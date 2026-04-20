<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YoutubeMetricSnapshot extends Model
{
    protected $fillable = [
        'user_id',
        'label',
        'rows',
        'form_context',
    ];

    protected function casts(): array
    {
        return [
            'rows' => 'array',
            'form_context' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
