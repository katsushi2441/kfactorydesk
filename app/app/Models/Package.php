<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 現物（箱・パレット）。ラベルのバーコード1つが1件で、どの棚にあるかを持つ。
 * 動かすたびに移動の記録（PackageMove）を1行残す。
 */
class Package extends Model
{
    protected $guarded = [];

    protected $attributes = ['kind' => 'product', 'box_no' => 1];

    public const KINDS = ['product' => '製品', 'wip' => '中間品'];

    protected function casts(): array { return ['stored_at' => 'datetime', 'shipped_at' => 'datetime']; }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }

    public function lot(): BelongsTo { return $this->belongsTo(OrderLot::class, 'lot_id'); }

    public function rack(): BelongsTo { return $this->belongsTo(Rack::class); }

    public function moves(): HasMany { return $this->hasMany(PackageMove::class)->orderByDesc('at'); }

    public function kindLabel(): string { return self::KINDS[$this->kind] ?? (string) $this->kind; }

    /** 棚に入れる・別の棚へ移す */
    public function moveTo(Rack $rack, ?User $by = null): PackageMove
    {
        if ($this->shipped_at) {
            throw new \DomainException('この現物は、もう積み込み済みです。');
        }
        $from = $this->rack_id;
        if ($from === $rack->id) {
            throw new \DomainException('もう棚 '.$rack->code.' にあります。');
        }
        $this->update(['rack_id' => $rack->id, 'stored_at' => now()]);
        return PackageMove::create(['package_id' => $this->id, 'at' => now(), 'type' => $from ? 'move' : 'store', 'from_rack_id' => $from,
            'to_rack_id' => $rack->id, 'user_id' => $by?->id, 'user_name' => $by?->name]);
    }

    /** トラックに積み込む。受注の現物が全部積まれたら、受注を出荷済みにする */
    public function ship(?User $by = null): PackageMove
    {
        if ($this->shipped_at) {
            throw new \DomainException('この現物は、もう積み込み済みです。');
        }
        $from = $this->rack_id;
        $this->update(['rack_id' => null, 'shipped_at' => now()]);
        $m = PackageMove::create(['package_id' => $this->id, 'at' => now(), 'type' => 'ship', 'from_rack_id' => $from,
            'user_id' => $by?->id, 'user_name' => $by?->name]);
        $o = $this->order;
        $all = ! $o->packages()->where('kind', 'product')->whereNull('shipped_at')->exists();
        if ($this->kind === 'product' && $this->lot_id && ($l = $this->lot)) {
            // ロットに分けた受注: そのロットの箱を全部積んだらロットが出荷済み。受注は、全部のロットを出してから
            if (! $l->packages()->where('kind', 'product')->whereNull('shipped_at')->exists()) {
                $l->update(['status' => 'shipped', 'shipped_at' => now()]);
                AuditLog::note('ship', '出荷済み: '.$o->label().'（'.$l->label().'）', $by, 'order:'.$o->id);
            }
            $all = ! $o->lots()->where('status', '!=', 'shipped')->exists();
        }
        if ($this->kind === 'product' && $all) {
            $o->update(['status' => 'shipped', 'shipped_at' => now()]);
            AuditLog::note('ship', '出荷済み: '.$o->label(), $by, 'order:'.$o->id);
        }
        return $m;
    }
}
