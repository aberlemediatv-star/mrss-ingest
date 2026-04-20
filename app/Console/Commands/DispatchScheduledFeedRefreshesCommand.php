<?php

namespace App\Console\Commands;

use App\Jobs\RefreshFeedChannelJob;
use App\Models\FeedChannel;
use Illuminate\Console\Command;

final class DispatchScheduledFeedRefreshesCommand extends Command
{
    protected $signature = 'feeds:dispatch-scheduled-refreshes';

    protected $description = 'Queue background refresh jobs for all feed channels with schedule enabled';

    public function handle(): int
    {
        if (! config('mrss.schedule_refresh_enabled', true)) {
            return self::SUCCESS;
        }

        $count = 0;
        FeedChannel::query()
            ->where('is_active', true)
            ->where('schedule_enabled', true)
            ->orderBy('id')
            ->each(function (FeedChannel $channel) use (&$count): void {
                RefreshFeedChannelJob::dispatch($channel->id);
                $count++;
            });

        $this->info('Dispatched '.$count.' refresh job(s).');

        return self::SUCCESS;
    }
}
