<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 受注ごとの材料（その受注で使う数）。最初の工程に着手したときに在庫から引く */
class OrderMaterial extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['issued_at' => 'datetime', 'quantity' => 'float']; }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }

    public function material(): BelongsTo { return $this->belongsTo(Material::class); }
}
