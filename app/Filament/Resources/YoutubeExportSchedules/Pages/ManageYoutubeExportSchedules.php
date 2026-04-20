<?php

namespace App\Filament\Resources\YoutubeExportSchedules\Pages;

use App\Filament\Resources\YoutubeExportSchedules\YoutubeExportScheduleResource;
use Filament\Resources\Pages\ManageRecords;

class ManageYoutubeExportSchedules extends ManageRecords
{
    protected static string $resource = YoutubeExportScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
