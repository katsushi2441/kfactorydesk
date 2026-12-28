<?php

namespace App\Filament\Resources\SideResources\Pages;

use App\Filament\Resources\SideResources\SideResourceResource;
use Filament\Resources\Pages\EditRecord;

class EditSideResource extends EditRecord
{
    protected static string $resource = SideResourceResource::class;

    protected function getRedirectUrl(): string { return SideResourceResource::getUrl('index'); }
}
