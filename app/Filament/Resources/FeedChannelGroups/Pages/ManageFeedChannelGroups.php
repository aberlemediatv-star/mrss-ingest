<?php

namespace App\Filament\Resources\FeedChannelGroups\Pages;

use App\Filament\Resources\FeedChannelGroups\FeedChannelGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFeedChannelGroups extends ManageRecords
{
    protected static string $resource = FeedChannelGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
