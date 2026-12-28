<?php

namespace App\Filament\Resources\Racks\Pages;

use App\Filament\Resources\Racks\RackResource;
use Filament\Resources\Pages\EditRecord;

class EditRack extends EditRecord
{
    protected static string $resource = RackResource::class;

    protected function getRedirectUrl(): string { return RackResource::getUrl('index'); }

    protected function getHeaderActions(): array { return [\Filament\Actions\DeleteAction::make()]; }
}
