<?php

namespace App\Observers;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

final class AuditableModelObserver
{
    public function created(Model $model): void
    {
        AuditLogger::record($model, 'created', null, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        if ($model->getChanges() === []) {
            return;
        }

        $changes = $model->getChanges();
        $original = [];
        foreach (array_keys($changes) as $key) {
            $original[$key] = $model->getOriginal($key);
        }

        AuditLogger::record($model, 'updated', $original, $changes);
    }

    public function deleted(Model $model): void
    {
        AuditLogger::record($model, 'deleted', $model->getAttributes(), null);
    }
}
