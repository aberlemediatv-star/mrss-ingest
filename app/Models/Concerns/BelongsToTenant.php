<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('customer_id') !== null) {
                return;
            }

            $user = auth()->user();
            if ($user !== null && $user->customer_id !== null) {
                $model->setAttribute('customer_id', $user->customer_id);
            }
        });
    }
}
