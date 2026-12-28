<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 発注の案（frePPLe が組み直しのときに出す） */
class MaterialPlan extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['order_at' => 'datetime', 'arrive_at' => 'datetime', 'orders' => 'array', 'quantity' => 'float']; }

    public function material(): BelongsTo { return $this->belongsTo(Material::class); }

    public function planRun(): BelongsTo { return $this->belongsTo(PlanRun::class); }
}
