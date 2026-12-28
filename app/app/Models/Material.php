<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 材料。在庫・仕入先の日数・入荷の予定を持つ */
class Material extends Model
{
    protected $guarded = [];

    protected $attributes = ['active' => true, 'unit' => '枚', 'on_hand' => 0, 'lead_days' => 0, 'order_min' => 0, 'order_multiple' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'on_hand' => 'float', 'order_min' => 'float', 'order_multiple' => 'float'];
    }

    /** まだ受け入れていない入荷の予定 */
    public function arrivals(): HasMany { return $this->hasMany(MaterialArrival::class)->whereNull('received_at')->orderBy('due_date'); }

    public function orderMaterials(): HasMany { return $this->hasMany(OrderMaterial::class); }

    public function label(): string { return $this->code.' '.$this->name; }

    /** これから使う数（終わっていない受注で、まだ在庫から引いていない分） */
    public function need(): float
    {
        return (float) $this->orderMaterials()->whereNull('issued_at')->whereHas('order', fn ($q) => $q->whereIn('status', ['open', 'making']))->sum('quantity');
    }

    public function incoming(): float { return (float) $this->arrivals()->sum('quantity'); }

    /** 数の見せ方（小数は要るときだけ） */
    public static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.');
    }
}
