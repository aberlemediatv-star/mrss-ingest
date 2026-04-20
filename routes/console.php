<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('feeds:dispatch-scheduled-refreshes')
    ->everyFiveMinutes()
    ->when(fn () => config('mrss.schedule_refresh_enabled', true));

Schedule::command('youtube:dispatch-scheduled-exports')->hourly();
