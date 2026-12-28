<?php

namespace App\Filament\Resources\SideResources\Pages;

use App\Filament\Resources\SideResources\SideResourceResource;
use Filament\Resources\Pages\ListRecords;

class ListSideResources extends ListRecords
{
    protected static string $resource = SideResourceResource::class;

    protected function getHeaderActions(): array { return [\Filament\Actions\CreateAction::make()]; }
}
