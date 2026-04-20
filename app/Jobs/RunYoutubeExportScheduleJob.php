<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\YoutubeScheduledExportMail;
use App\Models\YoutubeExportSchedule;
use App\Services\YoutubeChannelExportService;
use App\Services\YoutubeExportFormStateMapper;
use App\Support\YoutubeExportColumnDefinitions;
use App\Support\YoutubeTabularExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class RunYoutubeExportScheduleJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(
        public int $scheduleId,
    ) {}

    public function handle(
        YoutubeChannelExportService $youtube,
        YoutubeExportFormStateMapper $mapper,
    ): void {
        $schedule = YoutubeExportSchedule::query()->find($this->scheduleId);
        if ($schedule === null || ! $schedule->enabled) {
            return;
        }

        $state = is_array($schedule->form_payload) ? $schedule->form_payload : [];
        $params = $mapper->toApiParams($state);
        $max = (int) ($state['max_videos'] ?? 50);
        $rows = $youtube->fetchVideos($params, $max);

        $columns = $state['export_columns'] ?? [];
        if (! is_array($columns) || $columns === []) {
            $columns = array_keys(YoutubeExportColumnDefinitions::LABELS);
        }
        $columns = array_values(array_filter(
            $columns,
            fn (string $c): bool => array_key_exists($c, YoutubeExportColumnDefinitions::LABELS),
        ));
        if ($columns === []) {
            $columns = array_keys(YoutubeExportColumnDefinitions::LABELS);
        }

        $labels = YoutubeExportColumnDefinitions::LABELS;
        $format = (string) ($state['export_format'] ?? 'csv');
        $delimiter = (string) ($state['csv_delimiter'] ?? 'semicolon');
        $delimiterChar = $delimiter === 'comma' ? ',' : ';';

        $base = YoutubeExportColumnDefinitions::filenameBase($rows, $params);

        try {
            if ($format === 'xlsx') {
                $body = YoutubeTabularExport::xlsxBinary($rows, $columns, $labels);
                Mail::to($schedule->recipient_email)->send(new YoutubeScheduledExportMail(
                    $schedule->label,
                    $body,
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    $base.'.xlsx',
                ));
            } else {
                $body = YoutubeTabularExport::csvContent($rows, $columns, $labels, $delimiterChar);
                Mail::to($schedule->recipient_email)->send(new YoutubeScheduledExportMail(
                    $schedule->label,
                    $body,
                    'text/csv; charset=UTF-8',
                    $base.'.csv',
                ));
            }
        } catch (Throwable $e) {
            throw $e;
        }

        $schedule->last_run_at = now();
        $schedule->next_run_at = $this->computeNextRun($schedule);
        $schedule->save();
    }

    private function computeNextRun(YoutubeExportSchedule $schedule): \DateTimeInterface
    {
        $hour = min(23, max(0, (int) $schedule->hour_utc));
        $step = $schedule->frequency === 'daily' ? '1 day' : '1 week';

        return now()->utc()->add($step)->setTime($hour, 0, 0);
    }
}
