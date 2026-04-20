<?php

namespace App\Filament\Resources\FtpDestinations\Pages;

use App\Filament\Resources\FtpDestinations\FtpDestinationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFtpDestinations extends ManageRecords
{
    protected static string $resource = FtpDestinationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
