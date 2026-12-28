<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoutingStep extends Model
{
    protected $guarded = [];

    public function routing(): BelongsTo { return $this->belongsTo(Routing::class); }

    public function resource(): BelongsTo { return $this->belongsTo(Machine::class, 'resource_id'); }

    protected function casts(): array { return ['resource_options' => 'array', 'side_resource_ids' => 'array']; }
}
