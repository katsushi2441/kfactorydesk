<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialArrival;
use App\Models\ResourceStop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * frePPLe（Community Edition・MIT）を計画のエンジンとして使う。REST API でつなぐだけで、frePPLe のコードは入れない。
 *  1. frePPLe の中身を空にして、いまの受注・工程・機械・稼働の時間を送る（frePPLe はこのシステム専用に1つ動かす）
 *  2. 計画を走らせる（有限能力）
 *  3. 工程ごとの計画（workorder）を読んで、開始・終了を返す
 * frePPLe は納期から逆算して、間に合う一番遅い時刻に置く（内蔵のエンジンは前詰め）。
 * 着手・確定の工程は frePPLe に送らず、その時間は機械の稼働を止めて表す。残りの工程は、その終わりより前には置かせない（fence）。
 * 材料: 在庫（buffer）・仕入先の日数（itemsupplier）・入荷の予定（発注済みの purchaseorder）・受注ごとの必要量（operationmaterial）を送る。
 *   frePPLe は、材料が入る日より前には工程を置かない。足りない分は発注の案（proposed の purchaseorder）を出すので、それを読んで $purchases に入れる。
 * 外注の引取日: 外注の次の工程は、引取日の始業より前には置かせない（fence）。
 * 名前のつなぎ: 受注=demand／材料=item（名前は M:コード）／受注の工程の並び=routing（名前は受注番号）／工程=operation（名前は 受注番号/工程の番号）／機械=resource。
 */
class FreppleEngine
{
    private const LOC = 'factory';
    private const CAL = 'worktime';

    private string $url;

    /** 発注の案（plan() のあとに読む）: [material_id, 数, 発注する日, 入る日, [受注番号 => 数]] */
    public array $purchases = [];

    public function __construct()
    {
        $this->url = (string) config('kfactorydesk.frepple.url');
    }

    /** @return array<int, array{0: Carbon, 1: Carbon}> */
    public function plan(Collection $orders, Carbon $now): array
    {
        if ($this->url === '') {
            throw new RuntimeException('frePPLe の場所（KFACTORYDESK_FREPPLE_URL）が決まっていません。');
        }
        $cal = new WorkCalendar();
        $this->purchases = [];
        $this->task('/execute/api/empty/?all=1');
        $this->param('currentdate', $now->format('Y-m-d H:i:s'));

        // 稼働の時間
        $this->put('calendar', [['name' => self::CAL, 'defaultvalue' => 0]]);
        $days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        $week = [];
        foreach ($days as $i => $d) {
            $week[$d] = in_array($i, $cal->days(), true);
        }
        $hm = fn (int $m) => sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
        $bucket = fn (string $c) => ['calendar' => $c, 'value' => 1, 'priority' => 10, 'starttime' => $hm($cal->startMin()), 'endtime' => $hm($cal->endMin() - 1).''] + $week;
        $this->post('calendarbucket', $bucket(self::CAL));
        $this->put('location', [['name' => self::LOC, 'available' => self::CAL]]);
        $this->put('customer', [['name' => 'customer']]);

        // 機械。止める時間と、動かさない工程がふさぐ時間は、機械ごとの稼働から抜く
        $blocked = [];
        foreach (ResourceStop::where('to_at', '>', $now)->get() as $st) {
            $blocked[$st->resource_id][] = [$st->from_at, $st->to_at];
        }
        $send = [];      // 受注 => 送る工程
        $fence = [];     // 受注 => 残りの工程を始めてよい時刻
        $after = [];     // 工程の id => この時刻より前には始めない（前の工程が外注で、引取日が決まっているとき）
        $outside = Machine::where('kind', 'outside')->pluck('id')->flip();
        foreach ($orders as $o) {
            $ready = $now->copy();
            foreach ($o->steps as $s) {
                if ($s->status === 'done') {
                    $ready = $this->later($ready, $s->actual_end ?? $s->plan_end);
                } elseif ($s->isFixed()) {
                    $from = $s->actual_start ?? $s->plan_start ?? $now;
                    $to = $s->status === 'started' ? $this->later($now, $s->plan_end ?? $cal->add($from, $s->minutes())) : ($s->plan_end ?? $from);
                    if ($s->resource_id && $to->gt($from)) {
                        $blocked[$s->resource_id][] = [$from, $to];
                    }
                    $ready = $this->later($ready, $to);
                } else {
                    $send[$o->id][] = $s;
                    if ($pick ?? null) {
                        $after[$s->id] = $pick;
                    }
                }
                $pick = $s->status !== 'done' && $s->pickup_date && $s->resource_id && $outside->has($s->resource_id)
                    ? $cal->align(Carbon::parse($s->pickup_date->toDateString().' 00:00')) : null;
            }
            $pick = null;
            $fence[$o->id] = $ready;
        }
        $res = Machine::where('active', true)->get();
        foreach ($res as $r) {
            $row = ['name' => $this->resName($r), 'location' => self::LOC, 'maximum' => 1];
            if ($r->kind === 'outside') {
                $row['constrained'] = false;   // 外注先は能力を数えない
            } elseif (! empty($blocked[$r->id])) {
                $c = 'worktime-'.$r->id;
                $this->put('calendar', [['name' => $c, 'defaultvalue' => 0]]);
                $this->post('calendarbucket', $bucket($c));
                foreach ($blocked[$r->id] as [$f, $t]) {
                    $this->post('calendarbucket', ['calendar' => $c, 'value' => 0, 'priority' => 1, 'startdate' => $f->format('Y-m-d\TH:i:s'), 'enddate' => $t->format('Y-m-d\TH:i:s')]);
                }
                $row['available'] = $c;
            }
            $this->put('resource', [$row]);
        }
        $resById = $res->keyBy('id');

        // 材料: 品目・仕入先と日数・在庫
        $mats = Material::where('active', true)->get()->keyBy('id');
        $matByName = [];
        if ($mats->isNotEmpty()) {
            $sup = $mats->map(fn (Material $m) => $this->supName($m))->unique()->values();
            $this->put('supplier', $sup->map(fn ($n) => ['name' => $n])->all());
            $this->put('item', $mats->map(fn (Material $m) => ['name' => $this->matName($m), 'description' => mb_substr($m->name, 0, 200)])->values()->all());
            foreach ($mats as $m) {
                $matByName[$this->matName($m)] = $m->id;
                $row = ['item' => $this->matName($m), 'supplier' => $this->supName($m), 'location' => self::LOC, 'leadtime' => ((int) $m->lead_days).' 00:00:00'];
                if ($m->order_min > 0) {
                    $row['sizeminimum'] = $m->order_min;
                }
                if ($m->order_multiple > 0) {
                    $row['sizemultiple'] = $m->order_multiple;
                }
                $this->post('itemsupplier', $row);
                $this->post('buffer', ['item' => $this->matName($m), 'location' => self::LOC, 'onhand' => max(0, $m->on_hand)]);
            }
        }

        // 受注ごとに、品目・工程の並び・工程・機械の割り当て・受注を送る
        $items = $routings = $ops = $opres = $opmat = $demands = [];
        foreach ($orders as $o) {
            if (empty($send[$o->id])) {
                continue;
            }
            $items[] = ['name' => $o->no, 'description' => mb_substr($o->item_name, 0, 200)];
            $routings[] = ['name' => $o->no, 'type' => 'routing', 'item' => $o->no, 'location' => self::LOC];
            foreach (array_values($send[$o->id]) as $i => $s) {
                $name = $o->no.'/'.$s->seq;
                $op = ['name' => $name, 'type' => 'time_per', 'location' => self::LOC, 'owner' => $o->no, 'priority' => $s->seq,
                    'duration' => $this->dur($s->setup_minutes * 60), 'duration_per' => $this->dur((float) $s->seconds_per_unit)];
                $notBefore = $this->later($i === 0 ? $fence[$o->id] : $now, $after[$s->id] ?? null);
                if ($notBefore->gt($now)) {
                    // fence は稼働の時間で数えられる（暦の時間で渡すと、その分だけ遅くなる。frePPLe 10.0 で実測）
                    $op['fence'] = $this->dur($cal->between($now, $notBefore) * 60);
                }
                $ops[] = $op;
                if ($s->resource_id && isset($resById[$s->resource_id])) {
                    $opres[] = ['operation' => $name, 'resource' => $this->resName($resById[$s->resource_id]), 'quantity' => 1];
                }
            }
            // 材料は、送る最初の工程の始まりで使う（もう在庫から引いた分は送らない）
            foreach ($o->materials as $m) {
                if (! $m->issued_at && $m->quantity > 0 && $o->quantity > 0 && isset($mats[$m->material_id])) {
                    $opmat[] = ['operation' => $o->no.'/'.$send[$o->id][0]->seq, 'item' => $this->matName($mats[$m->material_id]), 'quantity' => -round($m->quantity / $o->quantity, 6), 'type' => 'start'];
                }
            }
            $demands[] = ['name' => $o->no, 'item' => $o->no, 'location' => self::LOC, 'customer' => 'customer', 'quantity' => $o->quantity,
                'due' => $o->deadline()->format('Y-m-d\TH:i:s'), 'priority' => $o->priority, 'status' => 'open'];
        }
        if (! $demands) {
            return [];
        }
        $this->put('item', $items);
        $this->put('operation', $routings);   // 工程の並び（親）を先に入れないと、工程（子）が入らない
        $this->put('operation', $ops);
        foreach ($opres as $r) {
            $this->post('operationresource', $r);   // まとめて送ると重複と誤って判定される（frePPLe 10.0 で実測）ので1件ずつ
        }
        foreach ($opmat as $r) {
            $this->post('operationmaterial', $r);
        }
        $this->put('demand', $demands);
        $this->arrivals($mats, $now);

        $this->task('/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply');

        $bySeq = [];
        foreach ($orders as $o) {
            foreach ($send[$o->id] ?? [] as $s) {
                $bySeq[$o->no.'/'.$s->seq] = $s->id;
            }
        }
        $out = [];
        foreach ($this->get('/api/input/workorder/?format=json') as $w) {
            $id = $bySeq[$w['operation'] ?? ''] ?? null;
            if ($id && ! empty($w['startdate']) && ! empty($w['enddate'])) {
                $out[$id] = [Carbon::parse($w['startdate'], $now->getTimezone()), Carbon::parse($w['enddate'], $now->getTimezone())];
            }
        }
        if (! $out) {
            throw new RuntimeException('frePPLe から計画が返ってきませんでした。');
        }
        foreach ($this->get('/api/input/purchaseorder/?format=json&status=proposed') as $p) {
            $mid = $matByName[$p['item'] ?? ''] ?? null;
            if ($mid && ! empty($p['startdate']) && ! empty($p['enddate']) && (float) $p['quantity'] > 0) {
                $peg = [];
                foreach ((array) ($p['plan']['pegging'] ?? []) as $no => $q) {
                    $peg[(string) $no] = round((float) $q, 2);
                }
                // 発注する日が休みの日なら、その前の稼働日にする（早く発注するぶんには困らない）。今日より前にはしない
                $orderAt = Carbon::parse($p['startdate'], $now->getTimezone());
                for ($i = 0; $i < 14 && ! $cal->isWorkday($orderAt) && $orderAt->copy()->subDay()->startOfDay()->gte($now->copy()->startOfDay()); $i++) {
                    $orderAt = $orderAt->copy()->subDay()->startOfDay()->addMinutes($cal->endMin());
                }
                $this->purchases[] = [$mid, round((float) $p['quantity'], 2), $orderAt, Carbon::parse($p['enddate'], $now->getTimezone()), $peg];
            }
        }
        return $out;
    }

    /** つながるかを確かめる（設定の画面・コマンドから） */
    public function ping(): string
    {
        $r = $this->http()->timeout(4)->get($this->url.'/api/common/parameter/?format=json');
        if (! $r->successful()) {
            throw new RuntimeException('frePPLe につながりません（HTTP '.$r->status().'）。');
        }
        return 'frePPLe につながりました。';
    }

    /**
     * 入荷の予定（発注済み）を送る。frePPLe 10.0 は purchaseorder を API で作れない（500「column "startdate" specified more than once」・実測）ので、
     * CSV を取り込み用のフォルダに上げて、取り込みのタスクで入れる。前の回のファイルが残るので、0件でも見出しだけ上げて置きかえる。
     */
    private function arrivals(Collection $mats, Carbon $now): void
    {
        $csv = "reference,item,supplier,location,quantity,startdate,enddate,status\n";
        $n = 0;
        foreach (MaterialArrival::whereNull('received_at')->whereIn('material_id', $mats->keys())->get() as $a) {
            $m = $mats[$a->material_id];
            $due = $this->later($now, Carbon::parse($a->due_date->toDateString().' 00:00'));   // 予定の日を過ぎた分は、今日入るものとして数える
            $csv .= implode(',', ['ARR-'.$a->id, $this->csv($this->matName($m)), $this->csv($this->supName($m)), self::LOC, $a->quantity,
                $due->copy()->subDays((int) $m->lead_days)->format('Y-m-d H:i:s'), $due->format('Y-m-d H:i:s'), 'confirmed'])."\n";
            $n++;
        }
        $r = $this->auth()->timeout(120)
            ->attach('purchaseorder.csv', $csv, 'purchaseorder.csv')->post($this->url.'/execute/uploadtofolder/0/');
        if (! $r->successful() || ! str_contains($r->body(), 'OK')) {
            throw new RuntimeException('frePPLe へ入荷の予定を送れませんでした: '.mb_substr(strip_tags($r->body()), 0, 300));
        }
        if ($n > 0) {
            $this->task('/execute/api/importfromfolder/');
        }
    }

    private function csv(string $v): string { return '"'.str_replace('"', '""', $v).'"'; }

    private function matName(Material $m): string { return 'M:'.$m->code; }

    private function supName(Material $m): string { return trim((string) $m->supplier) !== '' ? trim((string) $m->supplier) : '仕入先'; }

    private function resName(Machine $r): string { return $r->code.' '.$r->name; }

    private function later(Carbon $a, ?Carbon $b): Carbon { return $b && $b->gt($a) ? $b->copy() : $a->copy(); }

    /** 秒を frePPLe の時間の書き方（HH:MM:SS.mmm）に */
    private function dur(float $sec): string
    {
        $whole = (int) floor($sec);
        return sprintf('%02d:%02d:%06.3f', intdiv($whole, 3600), intdiv($whole % 3600, 60), $sec - $whole + $whole % 60);
    }

    private ?string $jwt = null;

    private ?string $csrf = null;

    private function http()
    {
        return $this->auth()->acceptJson()->asJson()->timeout(120);
    }

    /** frePPLe の SECRET_KEY が設定にあれば、署名つきのトークン（JWT・HS256・10分）で通す。無ければユーザーとパスワード */
    private function auth()
    {
        $secret = (string) config('kfactorydesk.frepple.secret');
        if ($secret === '') {
            return Http::withBasicAuth((string) config('kfactorydesk.frepple.user'), (string) config('kfactorydesk.frepple.password'));
        }
        if ($this->jwt === null) {
            $b = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $head = $b(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])).'.'.$b(json_encode(['exp' => time() + 600, 'user' => (string) config('kfactorydesk.frepple.user')]));
            $this->jwt = $head.'.'.$b(hash_hmac('sha256', $head, $secret, true));
        }
        // トークンで通すと、書き込みには CSRF の印が要る（無いと「CSRF cookie not set」）。同じ値をクッキーとヘッダーに入れる
        $this->csrf ??= bin2hex(random_bytes(16));
        return Http::withToken($this->jwt)->withHeaders(['Cookie' => 'csrftoken='.$this->csrf, 'X-CSRFToken' => $this->csrf]);
    }

    private function get(string $path): array
    {
        $r = $this->http()->get($this->url.$path);
        if (! $r->successful()) {
            throw new RuntimeException("frePPLe の読み取りに失敗しました（{$path}・HTTP {$r->status()}）。");
        }
        return (array) $r->json();
    }

    /** まとめて入れる（先に空にしてあるので、新しく作るだけ。frePPLe の PUT は、あるものの上書きしかしない） */
    private function put(string $entity, array $rows): void
    {
        $r = $this->http()->post($this->url."/api/input/{$entity}/", $rows);
        if (! $r->successful()) {
            throw new RuntimeException("frePPLe への登録に失敗しました（{$entity}）: ".mb_substr($r->body(), 0, 300));
        }
    }

    private function post(string $entity, array $row): void
    {
        $r = $this->http()->post($this->url."/api/input/{$entity}/", $row);
        if (! $r->successful()) {
            throw new RuntimeException("frePPLe への登録に失敗しました（{$entity}）: ".mb_substr($r->body(), 0, 300));
        }
    }

    /** frePPLe の設定の値を入れる（空にしたあとは無いので作り、あれば上書き） */
    private function param(string $name, string $value): void
    {
        $r = $this->http()->post($this->url.'/api/common/parameter/', ['name' => $name, 'value' => $value]);
        if (! $r->successful()) {
            $r = $this->http()->put($this->url.'/api/common/parameter/', [['name' => $name, 'value' => $value]]);
        }
        if (! $r->successful()) {
            throw new RuntimeException("frePPLe の設定に失敗しました（{$name}）: ".mb_substr($r->body(), 0, 300));
        }
    }

    /** frePPLe のタスク（空にする・計画を走らせる）を投げて、終わるまで待つ */
    private function task(string $path): void
    {
        $r = $this->http()->post($this->url.$path);
        $id = $r->json('taskid');
        if (! $r->successful() || ! $id) {
            throw new RuntimeException("frePPLe のタスクを始められませんでした（{$path}）: ".mb_substr($r->body(), 0, 300));
        }
        // はじめは細かく、だんだん間をあけて聞く（0.15秒から、長くて0.8秒。合わせて2分まで）
        for ($i = 0, $waited = 0; $waited < 120000000; $i++) {
            usleep($w = min(800000, 150000 + $i * 50000));
            $waited += $w;
            $s = $this->http()->get($this->url.'/execute/api/status/?id='.$id)->json((string) $id) ?? [];
            $st = (string) ($s['status'] ?? '');
            if ($st === 'Done') {
                return;
            }
            if ($st === 'Failed' || $st === 'Canceled') {
                throw new RuntimeException('frePPLe のタスクが失敗しました: '.mb_substr((string) ($s['message'] ?? ''), 0, 300));
            }
        }
        throw new RuntimeException('frePPLe のタスクが2分たっても終わりません。');
    }
}
