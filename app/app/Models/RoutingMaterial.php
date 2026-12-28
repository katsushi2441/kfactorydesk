<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 工程の型で使う材料（製品1個あたりの数） */
class RoutingMaterial extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['quantity_per' => 'float']; }

    public function material(): BelongsTo { return $this->belongsTo(Material::class); }
}
