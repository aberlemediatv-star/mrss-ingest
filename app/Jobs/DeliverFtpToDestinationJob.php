<?php

namespace App\Jobs;

use App\Models\FeedChannel;
use App\Models\FtpDestination;
use App\Notifications\FeedOperationFailedNotification;
use App\Services\FtpDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

final class DeliverFtpToDestinationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(
        public int $feedChannelId,
        public int $ftpDestinationId,
    ) {}

    public function handle(FtpDeliveryService $ftpDelivery): void
    {
        $channel = FeedChannel::query()->with('credentialAccount')->findOrFail($this->feedChannelId);
        $dest = FtpDestination::query()->findOrFail($this->ftpDestinationId);

        try {
            $result = $ftpDelivery->deliver($channel, $dest);
            $bytes = $result['bytes_uploaded'] ?? 0;

            $channel->forceFill([
                'last_ftp_at' => now(),
                'last_ftp_bytes_uploaded' => $bytes,
                'last_ftp_error' => $result['errors'] !== [] ? implode("\n", $result['errors']) : null,
            ])->saveQuietly();
        } catch (\Throwable $e) {
            $channel->forceFill([
                'last_ftp_at' => now(),
                'last_ftp_error' => $e->getMessage(),
            ])->saveQuietly();

            $this->notifyFailure('FTP-Lieferung', $channel->name, $e->getMessage());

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
        $this->notifyFailure('FTP-Lieferung', $name, $e->getMessage());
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
