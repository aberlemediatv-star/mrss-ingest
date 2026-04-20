<?php

namespace App\Jobs;

use App\Models\FeedChannel;
use App\Notifications\FeedOperationFailedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use MrssIngest\Enrichment\TmdbEnricher;
use MrssIngest\FeedGenerator;

final class RefreshFeedChannelJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public int $feedChannelId,
    ) {}

    public function handle(FeedGenerator $feedGenerator): void
    {
        $channel = FeedChannel::query()
            ->where('is_active', true)
            ->with('credentialAccount')
            ->find($this->feedChannelId);

        if ($channel === null) {
            return;
        }

        TmdbEnricher::$lastHttpRequestCount = 0;
        $started = microtime(true);

        try {
            $selfUrl = rtrim((string) config('app.url'), '/').'/feed/'.$channel->slug;
            $feedGenerator->buildFromChannelWithItems($channel, $selfUrl);
            $durationMs = (int) round((microtime(true) - $started) * 1000);

            $channel->forceFill([
                'last_refresh_at' => now(),
                'last_refresh_duration_ms' => $durationMs,
                'last_tmdb_requests' => TmdbEnricher::$lastHttpRequestCount,
                'last_refresh_error' => null,
            ])->saveQuietly();
        } catch (\Throwable $e) {
            $channel->forceFill([
                'last_refresh_at' => now(),
                'last_refresh_duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'last_tmdb_requests' => TmdbEnricher::$lastHttpRequestCount,
                'last_refresh_error' => $e->getMessage(),
            ])->saveQuietly();

            $this->notifyFailure('Feed-Aktualisierung', $channel->name, $e->getMessage());

            throw $e;
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($e === null) {
            return;
        }

        $channel = FeedChannel::query()->find($this->feedChannelId);
        $name = $channel?->name ?? ('#'.$this->feedChannelId);
        $this->notifyFailure('Feed-Aktualisierung', $name, $e->getMessage());
    }

    private function notifyFailure(string $operation, string $target, string $message): void
    {
        $mail = config('mrss.alert_mail');
        if (is_string($mail) && $mail !== '') {
            Notification::route('mail', $mail)->notify(new FeedOperationFailedNotification($operation, $target, $message));
        }

        $webhook = config('mrss.alert_webhook_url');
        if (is_string($webhook) && $webhook !== '') {
            try {
                \Illuminate\Support\Facades\Http::timeout(5)->post($webhook, [
                    'operation' => $operation,
                    'target' => $target,
                    'message' => $message,
                ]);
            } catch (\Throwable) {
            }
        }
    }
}
