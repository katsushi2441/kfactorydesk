<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受注ごとの工程。計画（plan_start〜plan_end・どの機械）と実績（着手・完了）を持つ。
 * 着手した工程と「確定」にした工程は、組み直しで動かさない。
 */
class OrderStep extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'todo', 'locked' => false, 'setup_minutes' => 0, 'seconds_per_unit' => 0];

    public const STATUSES = ['todo' => 'まだ', 'started' => '着手', 'done' => '完了'];

    protected function casts(): array
    {
        return ['plan_start' => 'datetime', 'plan_end' => 'datetime', 'actual_start' => 'datetime', 'actual_end' => 'datetime',
            'pickup_date' => 'date', 'locked' => 'boolean', 'seconds_per_unit' => 'float', 'resource_options' => 'array', 'side_resource_ids' => 'array'];
    }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }

    public function lot(): BelongsTo { return $this->belongsTo(OrderLot::class, 'lot_id'); }

    /** この工程が、はじめから終わりまで使う人・金型（id） @return int[] */
    public function sideIds(): array { return array_values(array_unique(array_filter(array_map('intval', (array) $this->side_resource_ids)))); }

    /** この工程の受注（ロットに分けた受注は、その工程のロットとして見た受注。期限・遅れは、これで見る） */
    public function part(): Order
    {
        return $this->lot_id ? ($this->order->parts()->first(fn (Order $p) => $p->lotPart()?->id === $this->lot_id) ?? $this->order) : $this->order;
    }

    public function resource(): BelongsTo { return $this->belongsTo(Machine::class, 'resource_id'); }

    /** かかる時間（分）: 段取り＋数量×1個あたり。1分に満たなくても1分 */
    public function minutes(): int
    {
        $q = (int) (($this->lot_id ? $this->lot?->quantity : null) ?? $this->order?->quantity ?? 0);   // ロットの工程は、ロットの数量
        return max(1, (int) ceil($this->setup_minutes + $q * $this->seconds_per_unit / 60));
    }

    /**
     * この工程に使える機械（いまの機械を先頭に）。外注先は、ほかと入れかえない
     *
     * @return int[]
     */
    public function candidates(): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_merge([$this->resource_id], (array) $this->resource_options)))));
        return $this->resource_id ? $ids : [];
    }

    /** 組み直しで動かさない工程（着手・完了・確定） */
    public function isFixed(): bool { return $this->locked || $this->status !== 'todo'; }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }

    /** 看板のバーコードの番号（受注番号＋工程の番号2桁） */
    public function kanbanCode(): string { return $this->order->no.sprintf('%02d', $this->seq); }

    public function start(?User $by = null): void
    {
        if ($this->status !== 'todo') {
            throw new \DomainException('この工程は、もう'.$this->statusLabel().'になっています。');
        }
        $this->update(['status' => 'started', 'actual_start' => now(), 'started_by' => $by?->id]);
        $this->order->issueMaterials($by);
        $this->order->refreshStatus();
        AuditLog::note('step', '着手: '.$this->order->no.' '.$this->name, $by, 'step:'.$this->id);
    }

    public function finish(?User $by = null): void
    {
        if ($this->status === 'done') {
            throw new \DomainException('この工程は、もう完了になっています。');
        }
        $this->update(['status' => 'done', 'actual_start' => $this->actual_start ?? now(), 'actual_end' => now(), 'done_by' => $by?->id]);
        $this->order->issueMaterials($by);
        $this->order->refreshStatus();
        $this->order->fresh()->ensurePackages();   // できあがった受注（ロットに分けた受注は、できあがったロット）の箱を作る
        AuditLog::note('step', '完了: '.$this->order->no.' '.$this->name, $by, 'step:'.$this->id);
    }
}
