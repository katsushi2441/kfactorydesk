<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\OrderStep;
use App\Models\Routing;
use Filament\Resources\Pages\CreateRecord;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    /** 工程を1つも入れずに型を選んだときは、型の工程を写す */
    protected function afterCreate(): void
    {
        $rid = $this->data['routing_id'] ?? null;
        if ($rid && $this->record->steps()->count() === 0 && ($r = Routing::with(['steps', 'materials'])->find($rid))) {
            foreach ($r->steps as $s) {
                OrderStep::create(['order_id' => $this->record->id, 'seq' => $s->seq, 'name' => $s->name, 'resource_id' => $s->resource_id,
                    'setup_minutes' => $s->setup_minutes, 'seconds_per_unit' => $s->seconds_per_unit, 'setup_key' => $s->setup_key, 'setup_minutes_same' => $s->setup_minutes_same, 'resource_options' => $s->resource_options, 'side_resource_ids' => $s->side_resource_ids]);
            }
            if ($this->record->materials()->count() === 0) {
                foreach ($r->materials as $m) {
                    \App\Models\OrderMaterial::create(['order_id' => $this->record->id, 'material_id' => $m->material_id, 'quantity' => ceil($m->quantity_per * $this->record->quantity * 100) / 100]);
                }
            }
        }
    }

    protected function getRedirectUrl(): string { return OrderResource::getUrl('edit', ['record' => $this->record]); }
}
