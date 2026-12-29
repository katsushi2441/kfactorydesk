<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Material;
use App\Models\Order;
use App\Models\User;
use App\Models\WarehouseLinkRow;
use Illuminate\Support\Facades\Http;

/**
 * 倉庫管理（Kurage Warehouse Desk）とつなぐ。.env に KFACTORYDESK_WAREHOUSE_URL と KFACTORYDESK_WAREHOUSE_TOKEN を書いたときだけ動く。
 *  - 完成した受注（ロット）を、倉庫管理の「入荷の予定」に入れる（倉庫の人が受け入れて棚に入れる）
 *  - 出荷予定日のある受注（ロット）を、倉庫管理の「出荷の指示」に入れる
 *  - 倉庫管理で出荷済みになったら、こちらの受注（ロット）を出荷済みにする
 *  - 材料の在庫を、倉庫管理の「いまある数」に合わせる（品番が同じ材料だけ）
 * 同じものを2回送っても、倉庫管理の側は1件のまま（番号で見分ける）。送ったあとに数量や日付を変えても、倉庫管理の側は変わらない。
 */
class WarehouseLink
{
    public static function enabled(): bool { return config('kfactorydesk.warehouse.url') !== '' && config('kfactorydesk.warehouse.token') !== ''; }

    private static function call(string $method, string $path, array $data = []): array
    {
        $req = Http::withToken((string) config('kfactorydesk.warehouse.token'))->acceptJson()->timeout(20)->connectTimeout(5);
        $url = rtrim((string) config('kfactorydesk.warehouse.url'), '/').'/api/link'.$path;
        try {
            $r = $method === 'GET' ? $req->get($url, $data) : $req->post($url, $data);
        } catch (\Throwable $e) {
            throw new \DomainException('倉庫管理につながりません（'.$url.'）。');
        }
        $j = (array) $r->json();
        if (! $r->successful() || empty($j['ok'])) {
            throw new \DomainException('倉庫管理: '.($j['error'] ?? 'HTTP '.$r->status()));
        }
        return $j;
    }

    public static function ping(): array { return self::call('GET', '/ping'); }

    /** 倉庫管理の品番（バーコードにできる字）。規格品は受注の品番、別注は FD-受注番号 */
    public static function itemCode(Order $o): string
    {
        $c = strtoupper(trim((string) $o->item_code));
        return $c !== '' && preg_match('/^[A-Z0-9\-\.\/]{1,40}$/', $c) ? $c : 'FD-'.$o->no;
    }

    private static function ref(string $kind, Order $p): string { return 'FD-'.($kind === 'inbound' ? 'IN' : 'OUT').'-'.$p->no.(($l = $p->lotPart()) ? '-'.$l->lot_no : ''); }

    private static function line(Order $p): array
    {
        return ['item_code' => self::itemCode($p), 'item_name' => $p->item_name, 'unit' => $p->unit, 'quantity' => (int) $p->quantity];
    }

    /**
     * 同期する。返すのは、やったことの数と、うまくいかなかった受注の文。
     *
     * @return array{inbounds: int, outbounds: int, shipped: int, materials: int, errors: string[]}
     */
    public static function sync(?User $by = null): array
    {
        if (! self::enabled()) {
            throw new \DomainException('倉庫管理とつなぐ設定がありません（.env の KFACTORYDESK_WAREHOUSE_URL と KFACTORYDESK_WAREHOUSE_TOKEN）。');
        }
        $out = ['inbounds' => 0, 'outbounds' => 0, 'shipped' => 0, 'materials' => 0, 'errors' => []];
        $wh = (string) config('kfactorydesk.warehouse.code');
        $sent = WarehouseLinkRow::pluck('id', 'ext_ref');
        $parts = Order::with(['lots', 'customer', 'packages', 'steps'])->whereIn('status', ['open', 'making', 'made'])->get()
            ->flatMap(fn (Order $o) => $o->parts())->filter(fn (Order $p) => in_array($p->status, ['open', 'making', 'made'], true));
        foreach ($parts as $p) {
            try {
                // 出荷の指示: 出荷予定日が決まっているもの
                $ref = self::ref('outbound', $p);
                if ($p->ship_date && ! isset($sent[$ref])) {
                    $c = $p->customer;
                    $code = $c ? strtoupper(trim((string) $c->code)) : '';
                    $j = self::call('POST', '/outbounds', array_filter(['ext_ref' => $ref, 'warehouse' => $wh ?: null, 'ship_date' => $p->ship_date->toDateString(), 'carrier' => $p->carrier,
                        'note' => '受注 '.$p->partLabel(), 'partner' => $c && preg_match('/^[A-Z0-9\-]{1,20}$/', $code) ? ['code' => $code, 'name' => $c->name, 'address' => $c->ship_to] : null,
                        'lines' => [self::line($p)]], fn ($v) => $v !== null));
                    WarehouseLinkRow::create(['ext_ref' => $ref, 'kind' => 'outbound', 'order_id' => $p->id, 'order_lot_id' => $p->lotPart()?->id, 'warehouse_no' => $j['outbound']['no'] ?? null, 'status' => $j['outbound']['status'] ?? null]);
                    $out['outbounds']++;
                }
                // 入荷の予定: 完成したもの（倉庫の人が受け入れて棚に入れる）
                $ref = self::ref('inbound', $p);
                if ($p->status === 'made' && ! isset($sent[$ref])) {
                    $j = self::call('POST', '/inbounds', array_filter(['ext_ref' => $ref, 'warehouse' => $wh ?: null, 'due_date' => now()->toDateString(), 'note' => '完成品 受注 '.$p->partLabel(),
                        'lines' => [self::line($p)]], fn ($v) => $v !== null));
                    WarehouseLinkRow::create(['ext_ref' => $ref, 'kind' => 'inbound', 'order_id' => $p->id, 'order_lot_id' => $p->lotPart()?->id, 'warehouse_no' => $j['inbound']['no'] ?? null, 'status' => $j['inbound']['status'] ?? null]);
                    $out['inbounds']++;
                }
            } catch (\DomainException $e) {
                $out['errors'][] = $p->partLabel().': '.$e->getMessage();
            }
        }
        // 倉庫管理の側の状態を読む。出荷済みになったものを、こちらも出荷済みにする
        foreach (WarehouseLinkRow::whereNull('done_at')->get()->groupBy('kind') as $kind => $rows) {
            foreach ($rows->chunk(40) as $chunk) {
                try {
                    $j = self::call('GET', '/'.$kind.'s', ['refs' => $chunk->pluck('ext_ref')->implode(',')]);
                } catch (\DomainException $e) {
                    $out['errors'][] = $e->getMessage();
                    continue;
                }
                $got = collect($j[$kind.'s'] ?? [])->keyBy('ext_ref');
                foreach ($chunk as $row) {
                    if (! ($g = $got->get($row->ext_ref))) {
                        continue;
                    }
                    $done = $kind === 'outbound' ? ($g['shipped_at'] ?? null) : ($g['done_at'] ?? null);
                    $row->update(['status' => $g['status'], 'warehouse_no' => $g['no'], 'done_at' => $done ? \Illuminate\Support\Carbon::parse($done) : null]);
                    if ($kind === 'outbound' && $done && self::markShipped($row, $by)) {
                        $out['shipped']++;
                    }
                }
            }
        }
        // 材料の在庫: 品番が同じ材料だけ、倉庫管理の「いまある数」に合わせる
        try {
            $mats = Material::where('active', true)->get()->keyBy(fn ($m) => strtoupper($m->code));
            if ($mats->isNotEmpty()) {
                foreach ($mats->keys()->chunk(40) as $codes) {
                    $j = self::call('GET', '/stock', ['codes' => $codes->implode(',')]);
                    foreach ($j['items'] ?? [] as $i) {
                        $m = $mats->get($i['code']);
                        if ($m && round((float) $m->on_hand, 2) !== round((float) $i['on_hand'], 2)) {
                            $old = (float) $m->on_hand;
                            $m->update(['on_hand' => $i['on_hand']]);
                            AuditLog::note('warehouse', '倉庫管理の数に合わせた: 材料 '.$m->code.' '.$m->name.' '.$old.' → '.$i['on_hand'], $by, 'material:'.$m->id, $by ? 'user' : 'link');
                            $out['materials']++;
                        }
                    }
                }
            }
        } catch (\DomainException $e) {
            $out['errors'][] = $e->getMessage();
        }
        if ($out['inbounds'] || $out['outbounds'] || $out['shipped']) {
            AuditLog::note('warehouse', '倉庫管理と同期: 入荷の予定 '.$out['inbounds'].'・出荷の指示 '.$out['outbounds'].'・出荷済み '.$out['shipped'], $by, null, $by ? 'user' : 'link');
        }
        return $out;
    }

    /** 倉庫管理で出荷済みになった受注（ロット）を、こちらも出荷済みにする */
    private static function markShipped(WarehouseLinkRow $row, ?User $by): bool
    {
        $o = Order::with('lots')->find($row->order_id);
        if (! $o || in_array($o->status, ['shipped', 'cancelled'], true)) {
            return false;
        }
        $lot = $row->order_lot_id ? $o->lots->firstWhere('id', $row->order_lot_id) : null;
        if ($row->order_lot_id && (! $lot || $lot->status === 'shipped')) {
            return false;
        }
        // 現物（箱）があれば、積み込み済みにする（受注・ロットの状態は、その中で変わる）
        foreach ($o->packages()->where('kind', 'product')->whereNull('shipped_at')->when($lot, fn ($q) => $q->where('lot_id', $lot->id))->get() as $pk) {
            $pk->ship($by);
        }
        $o->refresh();
        if ($lot) {
            $lot->refresh();
            if ($lot->status !== 'shipped') {
                $lot->update(['status' => 'shipped', 'shipped_at' => $row->done_at ?? now()]);
                AuditLog::note('ship', '出荷済み（倉庫管理）: '.$o->label().'（'.$lot->label().'）', $by, 'order:'.$o->id, $by ? 'user' : 'link');
            }
            if (! $o->lots()->where('status', '!=', 'shipped')->exists() && $o->status !== 'shipped') {
                $o->update(['status' => 'shipped', 'shipped_at' => $row->done_at ?? now()]);
            }
        } elseif ($o->status !== 'shipped') {
            $o->update(['status' => 'shipped', 'shipped_at' => $row->done_at ?? now()]);
            AuditLog::note('ship', '出荷済み（倉庫管理）: '.$o->label(), $by, 'order:'.$o->id, $by ? 'user' : 'link');
        }
        return true;
    }

    public static function summary(array $r): string
    {
        return '入荷の予定 '.$r['inbounds'].' 件・出荷の指示 '.$r['outbounds'].' 件を送り、出荷済み '.$r['shipped'].' 件を受け取り、材料の在庫 '.$r['materials'].' 件を合わせました。'
            .($r['errors'] ? ' うまくいかなかったもの: '.implode(' ／ ', array_slice($r['errors'], 0, 5)) : '');
    }
}
