<?php

namespace App\Filament\Resources\Racks\Pages;

use App\Filament\Resources\Racks\RackResource;
use Filament\Resources\Pages\ListRecords;

class ListRacks extends ListRecords
{
    protected static string $resource = RackResource::class;

    protected function getHeaderActions(): array { return RackResource::canCreate() ? [\Filament\Actions\Action::make('labels')->label('棚番のラベルを印刷')->icon('heroicon-o-qr-code')->color('gray')->url(url('/labels/racks'))->openUrlInNewTab(), \Filament\Actions\CreateAction::make()] : []; }
}
