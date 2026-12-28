<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    /** ロットごとに見た受注（parts() が作る写し）。保存はできない */
    public bool $isPart = false;

    public function save(array $options = [])
    {
        if ($this->isPart) {
            throw new \LogicException('ロットごとに見た受注は保存できません。');
        }
        return parent::save($options);
    }

    public function lots(): HasMany { return $this->hasMany(OrderLot::class)->orderBy('lot_no'); }

    /** ロットごとに見た受注のとき、そのロット */
    public function lotPart(): ?OrderLot { return $this->isPart && $this->relationLoaded('lot') ? $this->getRelation('lot') : null; }

    /** 表示の番号（ロットに分けた受注は「受注番号（ロット2）」） */
    public function partLabel(): string { return $this->no.(($l = $this->lotPart()) ? '（'.$l->label().'）' : ''); }

    /**
     * ロットごとに見た受注。分けていない受注は、自分1つ。
     * 分けた受注は、ロットの数だけ写しを返す（数量・箱数・納期・出荷予定日・状態はロットのもの、工程と箱はそのロットの分だけ）。
     * 計画・期限・出荷の予定は、これを1件として扱う。
     *
     * @return Collection<int, Order>
     */
    public function parts(): Collection
    {
        if ($this->isPart || $this->lots->isEmpty()) {
            return collect([$this]);
        }
        $first = $this->lots->first()->id;
        return $this->lots->map(function (OrderLot $l) use ($first) {
            $c = clone $this;
            $c->isPart = true;
            $c->setRawAttributes(array_merge($this->getAttributes(), ['quantity' => $l->quantity, 'boxes' => $l->boxes, 'due_date' => $l->due_date->toDateString(),
                'ship_date' => $l->ship_date?->toDateString(), 'status' => $this->status === 'cancelled' ? 'cancelled' : $l->status, 'shipped_at' => $l->getRawOriginal('shipped_at')]), true);
            $c->setRelation('lot', $l);
            $c->setRelation('steps', $this->steps->filter(fn ($s) => $s->lot_id === $l->id || ($s->lot_id === null && $l->id === $first))->values());
            $c->setRelation('packages', $this->packages->filter(fn ($p) => $p->lot_id === $l->id)->values());
            return $c;
        })->values();
    }

    /** 受注の集まりを、ロットごとに見た受注の集まりにする（計画のエンジンが使う） */
    public static function chains(Collection $orders): Collection
    {
        return $orders->flatMap(fn (Order $o) => $o->parts())->values();
    }

    private static function baseName(string $name): string { return preg_replace('/（ロット\d+）$/u', '', $name); }

    /**
     * ロットに分ける（分納）。$rows は [['quantity' => , 'due_date' => , 'ship_date' => , 'boxes' => ], …]。
     * 1つ目のロットがいまの工程を引き継ぎ、2つ目からは工程を写す（工程の番号は 1 ずつ大きい。看板は受注番号＋その番号）。
     * まだ着手していない受注だけ。もう分けてある受注は、分け直す。
     */
    public function split(array $rows, ?User $by = null): void
    {
        $rows = array_values($rows);
        if ($this->status !== 'open' || $this->steps()->where('status', '!=', 'todo')->exists() || $this->packages()->exists()) {
            throw new \DomainException('着手した受注は、ロットに分けられません。');
        }
        if (count($rows) < 2 || count($rows) > 10) {
            throw new \DomainException('ロットは 2〜10 個にしてください。');
        }
        $sum = 0;
        foreach ($rows as $r) {
            if ((int) ($r['quantity'] ?? 0) < 1 || (int) ($r['boxes'] ?? 0) < 1 || empty($r['due_date'])) {
                throw new \DomainException('ロットごとに、数量・箱数・納期を入れてください。');
            }
            $sum += (int) $r['quantity'];
        }
        if ($sum !== (int) $this->quantity) {
            throw new \DomainException('ロットの数量の合計（'.number_format($sum).'）が、受注の数量（'.number_format($this->quantity).'）と合いません。');
        }
        DB::transaction(function () use ($rows, $by) {
            if ($this->lots()->exists()) {
                $this->unsplit();
            }
            $steps = $this->steps()->get();
            $seqs = $steps->pluck('seq')->flip();
            foreach ($steps as $s) {
                for ($k = 1; $k < count($rows); $k++) {
                    if ($s->seq + $k > 99 || $seqs->has($s->seq + $k)) {
                        throw new \DomainException('工程の「順」の間が足りません。工程の順を 10・20・30 のように空けてから分けてください。');
                    }
                }
            }
            foreach ($rows as $i => $r) {
                $lot = OrderLot::create(['order_id' => $this->id, 'lot_no' => $i + 1, 'quantity' => (int) $r['quantity'], 'boxes' => (int) $r['boxes'],
                    'due_date' => Carbon::parse($r['due_date'])->toDateString(), 'ship_date' => ! empty($r['ship_date']) ? Carbon::parse($r['ship_date'])->toDateString() : null]);
                foreach ($steps as $s) {
                    $name = self::baseName($s->name).'（'.$lot->label().'）';
                    if ($i === 0) {
                        $s->update(['lot_id' => $lot->id, 'name' => $name]);
                    } else {
                        $n = $s->replicate();
                        $n->fill(['seq' => $s->seq + $i, 'lot_id' => $lot->id, 'name' => $name, 'plan_start' => null, 'plan_end' => null, 'locked' => false]);
                        $n->save();
                    }
                }
            }
            $lots = $this->lots()->get();
            $this->update(['boxes' => $lots->sum('boxes'), 'due_date' => $lots->max('due_date'), 'ship_date' => $lots->max('ship_date') ?? $this->ship_date]);
            AuditLog::note('order', 'ロットに分けた: '.$this->label().'（'.$lots->map(fn ($l) => number_format($l->quantity).' '.$this->unit.'・出荷 '.(($l->ship_date ?? $l->due_date)->format('n/j')))->implode(' ／ ').'）', $by, 'order:'.$this->id);
        });
        $this->unsetRelation('lots')->unsetRelation('steps');
    }

    /** ロットをやめて、1つの受注に戻す（まだ着手していない受注だけ） */
    public function unsplit(?User $by = null): void
    {
        if ($this->steps()->where('status', '!=', 'todo')->exists() || $this->packages()->exists()) {
            throw new \DomainException('着手した受注は、ロットをやめられません。');
        }
        DB::transaction(function () use ($by) {
            $first = $this->lots()->orderBy('lot_no')->value('id');
            $this->steps()->whereNotNull('lot_id')->where('lot_id', '!=', $first)->get()->each->delete();
            foreach ($this->steps()->get() as $s) {
                $s->update(['lot_id' => null, 'name' => self::baseName($s->name)]);
            }
            $this->lots()->delete();
            if ($by) {
                AuditLog::note('order', 'ロットをやめた: '.$this->label(), $by, 'order:'.$this->id);
            }
        });
        $this->unsetRelation('lots')->unsetRelation('steps');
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
        if (! $this->isPart && $this->lots->isNotEmpty()) {   // ロットに分けた受注は、まだ出していないロットのうち一番早い期限
            $open = $this->parts()->filter(fn (Order $p) => $p->status !== 'shipped');
            return ($open->isNotEmpty() ? $open : $this->parts())->map(fn (Order $p) => $p->deadline())->sort()->first();
        }
        return Carbon::parse(($this->ship_date ?? $this->due_date)->toDateString().' '.config('kfactorydesk.work_end', '17:00'));
    }

    /** 計画どおりだと期限に遅れる（終わっている受注は数えない） */
    public function isLate(): bool
    {
        if (! $this->isPart && $this->lots->isNotEmpty()) {   // ロットのどれかが遅れる
            return $this->status !== 'cancelled' && $this->parts()->contains(fn (Order $p) => $p->isLate());
        }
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
        $this->lots()->get()->each->refreshStatus();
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
        $lots = $this->lots()->get();
        if ($lots->isNotEmpty()) {   // ロットに分けた受注は、できあがったロットの箱だけ作る（箱番は受注の通し）
            $n = 0;
            foreach ($lots as $l) {
                for ($i = 1; $i <= max(1, (int) $l->boxes); $i++) {
                    $n++;
                    if (in_array($l->status, ['made', 'shipped'], true)) {
                        Package::firstOrCreate(['label' => $this->no.sprintf('%02d', $n)], ['order_id' => $this->id, 'lot_id' => $l->id, 'kind' => 'product', 'box_no' => $n,
                            'quantity' => (int) ceil($l->quantity / max(1, (int) $l->boxes))]);
                    }
                }
            }
            return;
        }
        if (! in_array($this->status, ['made', 'shipped'], true)) {
            return;
        }
        for ($i = 1; $i <= max(1, (int) $this->boxes); $i++) {
            Package::firstOrCreate(['label' => $this->no.sprintf('%02d', $i)], ['order_id' => $this->id, 'kind' => 'product', 'box_no' => $i,
                'quantity' => (int) ceil($this->quantity / max(1, (int) $this->boxes))]);
        }
    }
}
