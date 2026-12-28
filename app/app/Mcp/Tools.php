<?php

namespace App\Mcp;

use App\Models\Order;
use App\Models\Package;
use App\Models\PlanRun;
use App\Models\Rack;
use RuntimeException;

/**
 * AI の道具（2026-12-28）。読むだけ。
 *  - factory_orders: 受注の一覧（状態・期限・計画の終わり・遅れ）
 *  - factory_order: 受注1件（工程の計画と実績・現物と棚）
 *  - factory_where: 受注番号かラベルの番号から、現物がどの棚にあるか
 *  - factory_shipments: 出荷の予定（日ごと。完成したか・棚にあるか）
 *  - factory_plan_runs: 組み直しの記録（いつ・なぜ・何件動いたか）
 *  - factory_materials: 材料の在庫・入荷の予定・これから使う数・過不足と、発注の案
 * 受注の登録・計画の組み直し・実績の入力・棚の移動・積み込みは、人が画面で行う。AI の道具は無い。
 */
class Tools
{
    public static function definitions(): array
    {
        $o = fn (array $props = [], array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        return [
            ['name' => 'factory_orders', 'description' => '受注の一覧（受注番号・得意先・品名・数量・出荷予定日・状態・計画の終わり・遅れるか）。終わっていない受注が既定。',
                'inputSchema' => $o(['q' => $str('受注番号・品名・得意先の一部'), 'status' => $str('open=受注 making=製造中 made=完成 shipped=出荷済み all=全部'), 'late_only' => ['type' => 'boolean', 'description' => '計画どおりだと期限に遅れる受注だけ']])],
            ['name' => 'factory_order', 'description' => '受注1件。工程ごとの機械・計画の開始と終了・実績・確定の印、現物（箱）と棚。',
                'inputSchema' => $o(['no' => $str('受注番号')], ['no'])],
            ['name' => 'factory_where', 'description' => '現物がどの棚にあるか。受注番号（その受注の箱すべて）か、ラベルの番号（1箱）で引く。',
                'inputSchema' => $o(['code' => $str('受注番号かラベルの番号')], ['code'])],
            ['name' => 'factory_shipments', 'description' => '出荷の予定（日ごと）。受注ごとに、完成したか・箱がどの棚にあるか・積み込んだ箱の数。',
                'inputSchema' => $o(['from' => $str('YYYY-MM-DD から（既定は今日）'), 'to' => $str('YYYY-MM-DD まで（既定は from の7日後）')])],
            ['name' => 'factory_plan_runs', 'description' => '計画の組み直しの記録（新しい順）。いつ・だれが・理由・エンジン・動いた工程の数・遅れる受注の数。',
                'inputSchema' => $o([])],
            ['name' => 'factory_materials', 'description' => '材料ごとの在庫・入荷の予定（発注済み）・これから使う数・過不足と、直近の組み直しで出た発注の案（frePPLe のエンジンのときだけ出る）。',
                'inputSchema' => $o([])],
        ];
    }

    /** @return array{0: mixed, 1: string} */
    public static function call(string $name, array $a, string $client): array
    {
        return match ($name) {
            'factory_orders' => self::orders($a),
            'factory_order' => self::order($a),
            'factory_where' => self::where($a),
            'factory_shipments' => self::shipments($a),
            'factory_plan_runs' => self::planRuns(),
            'factory_materials' => self::materials(),
            default => throw new RuntimeException("「{$name}」という道具はありません。受注の登録・計画の組み直し・実績の入力・棚の移動・積み込みは人が画面で行います。"),
        };
    }

    private static function materials(): array
    {
        $rows = \App\Models\Material::where('active', true)->with('arrivals')->orderBy('code')->get()->map(function ($m) {
            $need = $m->need();
            $in = (float) $m->arrivals->sum('quantity');
            return ['code' => $m->code, 'name' => $m->name, 'unit' => $m->unit, 'on_hand' => $m->on_hand, 'incoming' => $in, 'need' => $need, 'balance' => round($m->on_hand + $in - $need, 2),
                'supplier' => $m->supplier, 'lead_days' => $m->lead_days,
                'arrivals' => $m->arrivals->map(fn ($a) => ['due_date' => $a->due_date->toDateString(), 'quantity' => $a->quantity, 'note' => $a->note])->all()];
        })->all();
        $run = PlanRun::where('status', 'done')->orderByDesc('id')->first();
        $plans = $run ? $run->materialPlans()->with('material')->get()->map(fn ($p) => ['material' => $p->material->code, 'name' => $p->material->name, 'quantity' => $p->quantity,
            'order_by' => $p->order_at->format('Y-m-d'), 'arrive' => $p->arrive_at->format('Y-m-d'), 'for_orders' => $p->orders])->all() : [];
        $short = count(array_filter($rows, fn ($r) => $r['balance'] < 0));
        return [['materials' => $rows, 'purchase_proposals' => $plans, 'plan_engine' => $run?->engineLabel(),
            'note' => '発注の案は、計画のエンジンが frePPLe のときだけ出ます。内蔵のエンジンは材料を見ずに計画します。'], '材料 '.count($rows).' 件・足りない材料 '.$short.' 件・発注の案 '.count($plans).' 件'];
    }

    private static function date(string $s): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            throw new RuntimeException("日付「{$s}」は YYYY-MM-DD の形で渡してください。");
        }
        return $s;
    }

    private static function orderRow(Order $o): array
    {
        return ['no' => $o->no, 'customer' => $o->customer?->name, 'item' => $o->item_name, 'quantity' => $o->quantity, 'unit' => $o->unit,
            'due_date' => $o->due_date?->toDateString(), 'ship_date' => $o->ship_date?->toDateString(), 'carrier' => $o->carrier,
            'status' => $o->statusLabel(), 'plan_end' => $o->planEnd()?->format('Y-m-d H:i'), 'late' => $o->isLate()]
            + ($o->lotPart() ? ['lot' => $o->lotPart()->lot_no] : []);
    }

    private static function orders(array $a): array
    {
        $st = (string) ($a['status'] ?? '');
        $q = Order::with(['customer', 'steps'])->orderBy('ship_date')->orderBy('no');
        if ($st === '') {
            $q->whereIn('status', ['open', 'making', 'made']);
        } elseif ($st !== 'all') {
            $q->where('status', $st);
        }
        if (($w = trim((string) ($a['q'] ?? ''))) !== '') {
            $q->where(fn ($x) => $x->where('no', 'like', "%{$w}%")->orWhere('item_name', 'like', "%{$w}%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$w}%")));
        }
        $rows = $q->limit(300)->get()->filter(fn (Order $o) => empty($a['late_only']) || $o->isLate())->map(fn (Order $o) => self::orderRow($o))->values()->all();
        return [['orders' => $rows], '受注 '.count($rows).' 件'];
    }

    private static function order(array $a): array
    {
        $o = Order::with(['customer', 'steps.resource', 'packages.rack'])->where('no', trim((string) ($a['no'] ?? '')))->first();
        if (! $o) {
            throw new RuntimeException('その受注番号の受注はありません。');
        }
        $sideNames = \App\Models\SideResource::pluck('name', 'id');
        $r = self::orderRow($o) + [
            'lots' => $o->lots->map(fn ($l) => ['lot' => $l->lot_no, 'quantity' => $l->quantity, 'boxes' => $l->boxes, 'due_date' => $l->due_date->toDateString(), 'ship_date' => $l->ship_date?->toDateString(), 'status' => Order::STATUSES[$l->status] ?? $l->status])->all(),
            'steps' => $o->steps->map(fn ($s) => ['seq' => $s->seq, 'name' => $s->name, 'lot' => $s->lot?->lot_no, 'people_and_dies' => array_values(array_filter(array_map(fn ($id) => $sideNames[$id] ?? null, $s->sideIds()))), 'resource' => $s->resource?->name, 'minutes' => $s->minutes(), 'status' => $s->statusLabel(), 'locked' => $s->locked,
                'plan_start' => $s->plan_start?->format('Y-m-d H:i'), 'plan_end' => $s->plan_end?->format('Y-m-d H:i'),
                'actual_start' => $s->actual_start?->format('Y-m-d H:i'), 'actual_end' => $s->actual_end?->format('Y-m-d H:i'), 'pickup_date' => $s->pickup_date?->toDateString()])->all(),
            'packages' => $o->packages->map(fn (Package $p) => self::packageRow($p))->all(),
        ];
        return [$r, '受注 '.$o->no];
    }

    private static function packageRow(Package $p): array
    {
        return ['label' => $p->label, 'kind' => $p->kindLabel(), 'box_no' => $p->box_no, 'quantity' => $p->quantity,
            'rack' => $p->rack?->code, 'zone' => $p->rack?->zone, 'stored_at' => $p->stored_at?->format('Y-m-d H:i'), 'shipped_at' => $p->shipped_at?->format('Y-m-d H:i')];
    }

    private static function where(array $a): array
    {
        $c = trim((string) ($a['code'] ?? ''));
        $ps = Package::with(['rack', 'order'])->where('label', $c)->get();
        if ($ps->isEmpty()) {
            $ps = Package::with(['rack', 'order'])->whereHas('order', fn ($o) => $o->where('no', $c))->orderBy('kind')->orderBy('box_no')->get();
        }
        if ($ps->isEmpty()) {
            throw new RuntimeException('その番号の現物はありません（まだ完成していないか、番号が違います）。');
        }
        return [['order' => $ps->first()->order->no, 'item' => $ps->first()->order->item_name, 'packages' => $ps->map(fn ($p) => self::packageRow($p))->all()], '現物 '.$ps->count().' 件'];
    }

    private static function shipments(array $a): array
    {
        $from = self::date((string) ($a['from'] ?? now()->toDateString()));
        $to = self::date((string) ($a['to'] ?? \Illuminate\Support\Carbon::parse($from)->addDays(7)->toDateString()));
        $rows = \App\Filament\Pages\Shipments::between($from, $to)->map(fn ($r) => $r['o'])
            ->map(function (Order $o) {
                $prod = $o->packages->where('kind', 'product');
                return self::orderRow($o) + ['boxes' => $o->boxes, 'boxes_in_rack' => $prod->whereNotNull('rack_id')->count(), 'boxes_shipped' => $prod->whereNotNull('shipped_at')->count(),
                    'racks' => $prod->whereNotNull('rack_id')->map(fn ($p) => $p->rack->code)->unique()->values()->all()];
            })->all();
        return [['from' => $from, 'to' => $to, 'shipments' => $rows], '出荷の予定 '.count($rows).' 件'];
    }

    private static function planRuns(): array
    {
        $rows = PlanRun::orderByDesc('id')->limit(30)->get()->map(fn (PlanRun $r) => ['id' => $r->id, 'at' => $r->at->format('Y-m-d H:i'), 'by' => $r->user_name, 'engine' => $r->engineLabel(),
            'reason' => $r->reason, 'status' => $r->status, 'steps_total' => $r->steps_total, 'steps_moved' => $r->steps_moved, 'orders_late' => $r->orders_late, 'message' => $r->message])->all();
        return [['runs' => $rows], '組み直しの記録 '.count($rows).' 件'];
    }
}
