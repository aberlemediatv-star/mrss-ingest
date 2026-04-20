<?php

namespace App\Support;

use Illuminate\Support\Facades\App;

final class Installer
{
    public static function lockPath(): string
    {
        return storage_path('app/.installed');
    }

    public static function isInstalled(): bool
    {
        if (App::environment('testing')) {
            return true;
        }

        return is_file(self::lockPath());
    }

    public static function markInstalled(): void
    {
        $dir = dirname(self::lockPath());
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(self::lockPath(), json_encode([
            'installed_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    }
}
