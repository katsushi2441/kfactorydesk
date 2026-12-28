<?php

namespace App\Filament\Resources\Routings\Pages;

use App\Filament\Resources\Routings\RoutingResource;
use Filament\Resources\Pages\EditRecord;

class EditRouting extends EditRecord
{
    protected static string $resource = RoutingResource::class;

    protected function getRedirectUrl(): string { return RoutingResource::getUrl('index'); }

    protected function getHeaderActions(): array { return [\Filament\Actions\DeleteAction::make()]; }
}
