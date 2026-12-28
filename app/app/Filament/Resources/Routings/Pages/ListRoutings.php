<?php

namespace App\Filament\Resources\Routings\Pages;

use App\Filament\Resources\Routings\RoutingResource;
use Filament\Resources\Pages\ListRecords;

class ListRoutings extends ListRecords
{
    protected static string $resource = RoutingResource::class;

    protected function getHeaderActions(): array { return RoutingResource::canCreate() ? [\Filament\Actions\CreateAction::make()] : []; }
}
