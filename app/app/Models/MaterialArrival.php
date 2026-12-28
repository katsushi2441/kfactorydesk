<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** 入荷の予定（発注済み）。受け入れると在庫に足す */
class MaterialArrival extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['due_date' => 'date', 'received_at' => 'datetime', 'quantity' => 'float']; }

    public function material(): BelongsTo { return $this->belongsTo(Material::class); }

    public function receive(?User $by = null): void
    {
        if ($this->received_at) {
            throw new \DomainException('この入荷は、もう受け入れてあります。');
        }
        DB::transaction(function () use ($by) {
            $this->update(['received_at' => now()]);
            $this->material->increment('on_hand', $this->quantity);
            AuditLog::note('material', '入荷を受け入れた: '.$this->material->label().' '.Material::num($this->quantity).' '.$this->material->unit, $by, 'material:'.$this->material_id);
        });
    }
}
