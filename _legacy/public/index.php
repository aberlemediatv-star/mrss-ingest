<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use MrssIngest\App;
use MrssIngest\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

$envFile = dirname(__DIR__) . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with(trim($line), '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv("{$k}={$v}");
        }
    }
}

header('X-Powered-By: MRSS-Ingest');

try {
    if (!isset($_GET['source']) || $_GET['source'] === '') {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "MRSS-Ingest: set ?source=youtube|drive|gcs|dropbox and params.\n"
            . "Examples:\n"
            . "  ?source=youtube&channel_id=UC…&format=mrss\n"
            . "  ?source=youtube&handle=@…&format=rss2\n"
            . "  ?source=drive&folder_id=…\n"
            . "  ?source=gcs&bucket=my-bucket&prefix=videos/\n"
            . "  ?source=dropbox&path=/Videos\n"
            . "Formats: mrss (default), rss2, atom. Add tmdb=0 to skip TMDB.\n";

        exit;
    }

    $config = Config::fromEnv();
    $http = new Client(['timeout' => 60]);
    $app = new App($config, $http);
    $xml = $app->run($_GET);
    header('Content-Type: ' . $app->contentType($_GET));
    echo $xml;
} catch (Throwable $e) {
    $code = $e instanceof InvalidArgumentException ? 400 : 500;
    http_response_code($code);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Error: ' . $e->getMessage();
}
