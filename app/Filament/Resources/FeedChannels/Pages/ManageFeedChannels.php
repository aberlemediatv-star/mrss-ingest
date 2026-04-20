<?php

namespace App\Filament\Resources\FeedChannels\Pages;

use App\Filament\Resources\FeedChannels\FeedChannelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFeedChannels extends ManageRecords
{
    protected static string $resource = FeedChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
