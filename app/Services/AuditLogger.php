<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(Model $model, string $event, ?array $old, ?array $new): void
    {
        $old = self::sanitize($old);
        $new = self::sanitize($new);
        if (is_array($new) && array_key_exists('password', $new)) {
            $new['password'] = '[redacted]';
        }

        AuditLog::query()->create([
            'user_id' => auth()->id(),
            'auditable_type' => $model::class,
            'auditable_id' => (int) $model->getKey(),
            'event' => $event,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => Request::ip(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $data
     * @return array<string, mixed>|null
     */
    private static function sanitize(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }
        unset($data['password'], $data['remember_token']);

        return $data;
    }
}
