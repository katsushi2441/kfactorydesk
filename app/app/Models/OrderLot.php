<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 受注を分けたロット（分納）。ロットごとに、数量・納期・出荷予定日・箱数を持ち、工程が別々に流れる。
 * 看板の番号は、受注番号＋工程の番号2桁のまま（2つ目のロットの工程は、番号が 1 ずつ大きい: 10 → 11）。
 */
class OrderLot extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'boxes' => 1];

    protected function casts(): array { return ['due_date' => 'date', 'ship_date' => 'date', 'shipped_at' => 'datetime']; }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }

    public function steps(): HasMany { return $this->hasMany(OrderStep::class, 'lot_id')->orderBy('seq'); }

    public function packages(): HasMany { return $this->hasMany(Package::class, 'lot_id')->orderBy('box_no'); }

    public function label(): string { return 'ロット'.$this->lot_no; }

    /** 工程の実績から状態を決め直す（出荷済みはそのまま） */
    public function refreshStatus(): void
    {
        if ($this->status === 'shipped') {
            return;
        }
        $steps = $this->steps()->get();
        $st = 'open';
        if ($steps->isNotEmpty() && $steps->every(fn ($s) => $s->status === 'done')) {
            $st = 'made';
        } elseif ($steps->contains(fn ($s) => $s->status !== 'todo')) {
            $st = 'making';
        }
        if ($st !== $this->status) {
            $this->update(['status' => $st]);
        }
    }
}
