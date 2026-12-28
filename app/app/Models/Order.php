<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 受注。受注番号（no）が、工程・看板・ラベル・棚・出荷をつなぐ鍵。
 * 状態は工程の実績と出荷から決まる（人が直接は選ばない。取り消しだけ人が付ける）。
 */
class Order extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'priority' => 5, 'unit' => '枚', 'boxes' => 1];

    public const STATUSES = ['open' => '受注', 'making' => '製造中', 'made' => '完成', 'shipped' => '出荷済み', 'cancelled' => '取り消し'];

    protected function casts(): array { return ['due_date' => 'date', 'ship_date' => 'date', 'shipped_at' => 'datetime']; }

    protected static function booted(): void
    {
        static::created(fn (Order $o) => auth()->check() ? AuditLog::note('order', '受注を入れた: '.$o->label(), null, 'order:'.$o->id) : null);
        static::updated(function (Order $o) {
            $ch = array_intersect(array_keys($o->getChanges()), ['due_date', 'ship_date', 'quantity', 'priority', 'carrier', 'customer_id', 'item_name']);
            if (auth()->check() && $ch) {
                AuditLog::note('order', '受注を直した: '.$o->label().'（'.implode('・', $ch).'）', null, 'order:'.$o->id);
            }
        });
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }

    public function steps(): HasMany { return $this->hasMany(OrderStep::class)->orderBy('seq'); }

    public function packages(): HasMany { return $this->hasMany(Package::class)->orderBy('kind')->orderBy('box_no'); }

    public function materials(): HasMany { return $this->hasMany(OrderMaterial::class); }

    /** 材料を在庫から引く（最初の工程に着手・完了したとき。もう引いた分は引かない） */
    public function issueMaterials(?User $by = null): void
    {
        foreach ($this->materials()->whereNull('issued_at')->with('material')->get() as $m) {
            $m->update(['issued_at' => now()]);
            $m->material->decrement('on_hand', $m->quantity);
            AuditLog::note('material', '材料を出した: '.$this->no.' '.$m->material->label().' '.Material::num($m->quantity).' '.$m->material->unit, $by, 'material:'.$m->material_id);
        }
    }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }

    public function label(): string { return "{$this->no} {$this->item_name}"; }

    /** 計画のうえでの完成（最後の工程の終わり） */
    public function planEnd(): ?Carbon
    {
        $e = $this->steps->max('plan_end');
        return $e ? Carbon::parse($e) : null;
    }

    /** 間に合わせる期限: 出荷予定日（無ければ納期）の、1日の終業 */
    public function deadline(): Carbon
    {
        return Carbon::parse(($this->ship_date ?? $this->due_date)->toDateString().' '.config('kfactorydesk.work_end', '17:00'));
    }

    /** 計画どおりだと期限に遅れる（終わっている受注は数えない） */
    public function isLate(): bool
    {
        if (in_array($this->status, ['made', 'shipped', 'cancelled'], true)) {
            return false;
        }
        $e = $this->planEnd();
        return $e !== null && $e->gt($this->deadline());
    }

    /** 工程の実績から状態を決め直す（出荷済み・取り消しはそのまま） */
    public function refreshStatus(): void
    {
        if (in_array($this->status, ['shipped', 'cancelled'], true)) {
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

    /** 製品のラベルの番号（受注番号＋箱番2桁）。箱の数だけ現物を作る（あるものは作らない） */
    public function ensurePackages(): void
    {
        for ($i = 1; $i <= max(1, (int) $this->boxes); $i++) {
            Package::firstOrCreate(['label' => $this->no.sprintf('%02d', $i)], ['order_id' => $this->id, 'kind' => 'product', 'box_no' => $i,
                'quantity' => (int) ceil($this->quantity / max(1, (int) $this->boxes))]);
        }
    }
}
