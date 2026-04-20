<?php

namespace App\Services;

final class EnvFileWriter
{
    /**
     * Merge key/value pairs into .env (create from .env.example if missing).
     *
     * @param  array<string, string|int|bool|null>  $values
     */
    public function merge(array $values, string $basePath = ''): void
    {
        $basePath = $basePath ?: base_path();
        $envPath = $basePath.'/.env';
        $examplePath = $basePath.'/.env.example';

        $content = is_file($envPath)
            ? (string) file_get_contents($envPath)
            : (is_file($examplePath) ? (string) file_get_contents($examplePath) : '');

        $lines = $content === '' ? [] : (preg_split('/\r\n|\r|\n/', $content) ?: []);

        $indexByKey = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/s', (string) $line, $m)) {
                $indexByKey[$m[1]] = $i;
            }
        }

        foreach ($values as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                continue;
            }
            $line = $key.'='.$this->escape((string) $value);
            if (isset($indexByKey[$key])) {
                $lines[$indexByKey[$key]] = $line;
            } else {
                $lines[] = $line;
                $indexByKey[$key] = count($lines) - 1;
            }
        }

        file_put_contents($envPath, implode("\n", $lines)."\n");
    }

    private function escape(string $value): string
    {
        if ($value === '') {
            return '""';
        }

        if (preg_match('/[\s#"\'\\\\]/u', $value)) {
            return '"'.str_replace(["\n", "\r", "\t", '\\', '"'], ['\n', '\r', '\t', '\\\\', '\"'], $value).'"';
        }

        return $value;
    }
}
