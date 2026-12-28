<?php

namespace App\Filament\Resources\SideResources\Pages;

use App\Filament\Resources\SideResources\SideResourceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSideResource extends CreateRecord
{
    protected static string $resource = SideResourceResource::class;

    protected function getRedirectUrl(): string { return SideResourceResource::getUrl('index'); }
}
