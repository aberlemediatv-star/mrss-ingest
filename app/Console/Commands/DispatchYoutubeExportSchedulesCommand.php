<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RunYoutubeExportScheduleJob;
use App\Models\YoutubeExportSchedule;
use Illuminate\Console\Command;

final class DispatchYoutubeExportSchedulesCommand extends Command
{
    protected $signature = 'youtube:dispatch-scheduled-exports';

    protected $description = 'Stellt fällige geplante YouTube-CSV/XLSX-Exporte in die Queue.';

    public function handle(): int
    {
        $count = 0;
        YoutubeExportSchedule::query()
            ->where('enabled', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->orderBy('id')
            ->each(function (YoutubeExportSchedule $schedule) use (&$count): void {
                RunYoutubeExportScheduleJob::dispatch($schedule->id);
                $count++;
            });

        $this->info("Dispatched {$count} job(s).");

        return self::SUCCESS;
    }
}
