<?php

namespace App\Filament\Resources\Machines\Pages;

use App\Filament\Resources\Machines\MachineResource;
use Filament\Resources\Pages\EditRecord;

class EditMachine extends EditRecord
{
    protected static string $resource = MachineResource::class;

    protected function getRedirectUrl(): string { return MachineResource::getUrl('index'); }

    protected function getHeaderActions(): array { return [\Filament\Actions\DeleteAction::make()]; }
}
