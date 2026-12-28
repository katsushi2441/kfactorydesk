<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialArrival;
use App\Models\Order;
use App\Models\ResourceStop;
use App\Models\SideResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * frePPLe（Community Edition・MIT）を計画のエンジンとして使う。REST API でつなぐだけで、frePPLe のコードは入れない。
 *  1. いまの受注・工程・機械・稼働の時間・材料を送る。はじめは空にして全部、2回目からは変わった分だけ（frePPLe はこのシステム専用に1つ動かす）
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

    private const CAL_ALWAYS = 'always';

    private string $url;

    /** 発注の案（plan() のあとに読む）: [material_id, 数, 発注する日, 入る日, [受注番号 => 数]] */
    public array $purchases = [];

    public function __construct()
    {
        $this->url = (string) config('kfactorydesk.frepple.url');
    }

    private const STATE = 'kfactorydesk.frepple.state';

    /**
     * 変わった分だけ送る（2026-12-28）。前に送った中身の控え（受注ごとの要約・機械の稼働・在庫・入荷の予定）をキャッシュに持ち、
     * 違う所だけを消して入れ直す。frePPLe 側の印（parameter kfactorydesk.sync）が控えと違うとき（ほかから空にされた・別の本体が使った）と、
     * 変わらないはずのもの（稼働の時間・機械・材料のマスタ）が変わったときは、空にして全部送り直す。途中で失敗したときも、全部送り直してやり直す。
     *
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    public function plan(Collection $orders, Carbon $now): array
    {
        if ($this->url === '') {
            throw new RuntimeException('frePPLe の場所（KFACTORYDESK_FREPPLE_URL）が決まっていません。');
        }
        try {
            return $this->sync($orders, $now, false);
        } catch (\Throwable $e) {
            // 1回だけ、少し待って全部送り直す（控えとのずれ・frePPLe 側の一時の混み合いは、これで直る）
            Cache::forget(self::STATE);
            Cache::forget(self::STATE.'.result');
            sleep(4);
            return $this->sync($orders, $now, true);
        }
    }

    /**
     * 材料だけを見させる（frePPLe＋OR-Tools の組み合わせのとき）。機械をふさぐ時間・工程の fence は送らない。
     * 機械の順番は OR-Tools が決めるので、frePPLe からは「どの受注が、どの在庫・入荷・発注の案を使うか」だけをもらう。
     * 送る中身が前と同じなら、計画を走らせずに前の結果を使う（ガントを手で動かしたあとの組み直しを速くする）。
     */
    public bool $materialsOnly = false;

    /** 材料の入り方（plan() のあとに読む）: [material_id, 数, 始まり, 入る日, [受注番号 => 数], proposed か confirmed] */
    public array $supplies = [];

    /** 直近の組み直しで、frePPLe の計画を走らせずに前の結果を使ったか */
    public bool $reused = false;

    /** 直近の組み直しで、全部送り直したか（記録・確かめ用） */
    public bool $full = false;

    /** 直近の組み直しで送った数（確かめ用）: 入れ直した受注・消した受注 */
    public array $sent = [];

    private function sync(Collection $orders, Carbon $now, bool $forceFull): array
    {
        $this->purchases = $this->supplies = [];
        $this->reused = false;
        $this->sent = ['orders' => 0, 'removed' => 0];
        $cal = new WorkCalendar();
        $res = Machine::where('active', true)->orderBy('id')->get();
        $mats = Material::where('active', true)->orderBy('id')->get()->keyBy('id');
        // 材料だけを見させるとき: 材料に関わる中身（受注の数・期限・優先度・使う材料、在庫、入荷の予定、休みの日）が前と同じ日のままなら、
        // frePPLe には何も送らず、前の結果を使う。機械・時刻・確定だけが変わった組み直し（ガントの手直し）は、ここで終わる
        $msig = md5(json_encode([$now->toDateString(), WorkCalendar::holidays(),
            $orders->map(fn (Order $o) => [$o->no, $o->quantity, $o->deadline()->format('Y-m-d H:i'), $o->priority,
                $o->materials->filter(fn ($m) => ! $m->issued_at)->map(fn ($m) => [$m->material_id, (float) $m->quantity])->values()->all()])->values()->all(),
            $mats->map(fn (Material $m) => [$m->id, (float) $m->on_hand, $m->lead_days, $m->order_min, $m->order_multiple])->values()->all(),
            MaterialArrival::whereNull('received_at')->orderBy('id')->get()->map(fn ($a) => [$a->material_id, (float) $a->quantity, (string) $a->due_date])->all()]));
        if ($this->materialsOnly && ! $forceFull && ($old = Cache::get(self::STATE.'.result')) && $old['sig'] === $msig) {
            $tz = $now->getTimezone();
            $this->supplies = array_map(fn ($r) => [$r[0], $r[1], Carbon::parse($r[2], $tz), Carbon::parse($r[3], $tz), $r[4], $r[5]], $old['supplies']);
            $this->reused = true;
            return [];
        }
        $sides = SideResource::where('active', true)->orderBy('id')->get()->keyBy('id');   // 人・金型（同時に使える数）
        $static = md5(json_encode(['v4', $sides->map(fn ($t) => [$t->id, max(1, (int) $t->capacity)])->values()->all(), $cal->shifts(), $res->map(fn ($r) => [$r->id, $r->code, $r->name, $r->kind])->all(),
            $mats->map(fn (Material $m) => [$m->id, $m->code, $m->name, $m->supplier, $m->lead_days, $m->order_min, $m->order_multiple])->values()->all(), WorkCalendar::holidays()]));
        $st = $forceFull ? null : Cache::get(self::STATE);
        if ($st && ($st['static'] !== $static || count($st['cals']) > 200 || $this->marker() !== $st['marker'])) {
            $st = null;
        }
        $this->full = $st === null;

        $dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        $hm = fn (int $m) => sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
        // 稼働の終わりは、その時刻ちょうどを渡す（frePPLe は終わりの時刻を含めない。1分前を渡すと毎日1分短くなる）。24:00 は書けないので 23:59:59
        $hmEnd = fn (int $m) => $m >= 1440 ? '23:59:59' : sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
        // 休みの日・臨時の出勤日（今日から半年先まで）
        $special = [];
        foreach (WorkCalendar::holidays() as $date => $kind) {
            if ($date >= $now->toDateString() && $date <= $now->copy()->addDays(183)->toDateString()) {
                $special[] = [$date, Carbon::parse($date)->addDay()->toDateString(), $kind];
            }
        }
        // 稼働（calendar）の中身: 交替ごとに、曜日と時刻。夜勤（次の日まで）は、その日の分と、次の日の朝の分に分けて入れる
        $buckets = function (string $c, WorkCalendar $wc) use ($dayNames, $hm, $hmEnd, $special) {
            $first = $wc->shifts()[0];
            $prio = 10;   // 同じ稼働の中で、優先度が同じ行は2つ入らない（frePPLe 10.0 で実測）ので、1つずつ変える
            foreach ($wc->shifts() as $sh) {
                $parts = [[$sh['days'], $sh['start'], min(1440, $sh['end'])]];
                if ($sh['end'] > 1440) {
                    $parts[] = [array_map(fn ($d) => ($d + 1) % 7, $sh['days']), 0, $sh['end'] - 1440];
                }
                foreach ($parts as [$ds, $from, $to]) {
                    $week = [];
                    foreach ($dayNames as $i => $d) {
                        $week[$d] = in_array($i, $ds, true);
                    }
                    $this->post('calendarbucket', ['calendar' => $c, 'value' => 1, 'priority' => $prio++, 'starttime' => $hm($from), 'endtime' => $hmEnd($to)] + $week);
                }
            }
            foreach ($special as [$date, $next, $kind]) {
                $this->post('calendarbucket', ['calendar' => $c, 'startdate' => $date.'T00:00:00', 'enddate' => $next.'T00:00:00'] + ($kind === 'off' ? ['value' => 0, 'priority' => 2]
                    : ['value' => 1, 'priority' => 3, 'starttime' => $hm($first['start']), 'endtime' => $hmEnd(min(1440, $first['end']))]));
            }
        };
        $matByName = [];
        foreach ($mats as $m) {
            $matByName[$this->matName($m)] = $m->id;
        }

        if ($this->full) {
            $this->task('/execute/api/empty/?all=1');
            $st = ['marker' => bin2hex(random_bytes(8)), 'static' => $static, 'cals' => [], 'rescal' => [], 'sidecal' => [], 'buffers' => [], 'orders' => [], 'arr' => ['hash' => '', 'refs' => []]];
            $this->param('currentdate', $now->format('Y-m-d H:i:s'));
            $this->param('plan.webservice', 'false');   // 計画を frePPLe の中に常駐させない（使わない。計画のタスクが 17 秒 → 11 秒・実測）
            $this->param('kfactorydesk.sync', $st['marker']);
            $this->put('calendar', [['name' => self::CAL, 'defaultvalue' => 0]]);
            $buckets(self::CAL, $cal);
            $this->put('location', [['name' => self::LOC, 'available' => self::CAL]]);
            $this->put('customer', [['name' => 'customer']]);
            // 機械。外注先は能力を数えない
            $this->put('resource', $res->map(fn (Machine $r) => ['name' => $this->resName($r), 'location' => self::LOC, 'maximum' => 1] + ($r->kind === 'outside' ? ['constrained' => false] : []))->values()->all());
            // 人・金型: 同時に使える数を上限にした資源。機械と違い、いつでも使える（工程の時間は機械の稼働で決まる）
            if ($sides->isNotEmpty()) {
                $this->put('calendar', [['name' => self::CAL_ALWAYS, 'defaultvalue' => 1]]);
                $this->put('resource', $sides->map(fn ($t) => ['name' => 'side-'.$t->id, 'location' => self::LOC, 'available' => self::CAL_ALWAYS, 'maximum' => max(1, (int) $t->capacity)])->values()->all());
            }
            // 材料: 品目・仕入先と日数
            if ($mats->isNotEmpty()) {
                $this->put('supplier', $mats->map(fn (Material $m) => $this->supName($m))->unique()->values()->map(fn ($n) => ['name' => $n])->all());
                $this->put('item', $mats->map(fn (Material $m) => ['name' => $this->matName($m), 'description' => mb_substr($m->name, 0, 200)])->values()->all());
                foreach ($mats as $m) {
                    $row = ['item' => $this->matName($m), 'supplier' => $this->supName($m), 'location' => self::LOC, 'leadtime' => ((int) $m->lead_days).' 00:00:00'];
                    if ($m->order_min > 0) {
                        $row['sizeminimum'] = $m->order_min;
                    }
                    if ($m->order_multiple > 0) {
                        $row['sizemultiple'] = $m->order_multiple;
                    }
                    $this->post('itemsupplier', $row);
                }
            }
        } else {
            $r = $this->http()->put($this->url.'/api/common/parameter/currentdate/', ['name' => 'currentdate', 'value' => $now->format('Y-m-d H:i:s')]);
            if (! $r->successful()) {
                throw new RuntimeException('frePPLe の設定に失敗しました（currentdate）: '.mb_substr($r->body(), 0, 300));
            }
        }

        // 止める時間と、動かさない工程がふさぐ時間は、機械ごとの稼働から抜く
        $blocked = [];
        foreach (ResourceStop::where('to_at', '>', $now)->orderBy('id')->get() as $stp) {
            $blocked[$stp->resource_id][] = [$stp->from_at, $stp->to_at];
        }
        $sideBusy = [];  // 人・金型 => 動かさない工程が使っている時間
        $send = [];      // 受注 => 送る工程
        $fence = [];     // 受注 => 残りの工程を始めてよい時刻
        $after = [];     // 工程の id => この時刻より前には始めない（前の工程が外注で、引取日が決まっているとき）
        $outside = $res->where('kind', 'outside')->pluck('id')->flip();
        // 機械の順番まで frePPLe に決めさせるときは、ロットに分けた受注をロットごとに1件として送る（ロットごとの出荷予定日に間に合わせる）。
        // 材料だけを見させるときは、受注ごとのまま（材料は受注ごとにまとめて持ち、最初の着手で使う）
        $units = $this->materialsOnly ? $orders : Order::chains($orders);
        $ukey = fn (Order $o) => $o->no.(($l = $o->lotPart()) ? '#'.$l->lot_no : '');
        foreach ($units as $o) {
            $ready = $now->copy();
            $pick = null;
            foreach ($o->steps as $s) {
                if ($s->status === 'done') {
                    $ready = $this->later($ready, $s->actual_end ?? $s->plan_end);
                } elseif ($s->isFixed()) {
                    $from = $s->actual_start ?? $s->plan_start ?? $now;
                    $to = $s->status === 'started' ? $this->later($now, $s->plan_end ?? WorkCalendar::forMachine($s->resource_id)->add($from, $s->minutes())) : ($s->plan_end ?? $from);
                    if ($s->resource_id && $to->gt($from)) {
                        $blocked[$s->resource_id][] = [$from, $to];
                    }
                    foreach ($to->gt($from) ? $s->sideIds() : [] as $sid) {
                        $sideBusy[$sid][] = [$from, $to];
                    }
                    $ready = $this->later($ready, $to);
                } else {
                    $send[$ukey($o)][] = $s;
                    if ($pick) {
                        $after[$s->id] = $pick;
                    }
                }
                $pick = $s->status !== 'done' && $s->pickup_date && $s->resource_id && $outside->has($s->resource_id)
                    ? $cal->align(Carbon::parse($s->pickup_date->toDateString().' 00:00')) : null;
            }
            $fence[$ukey($o)] = $ready;
        }

        // 機械の稼働: ふさぐ時間が変わった機械だけ、新しい稼働（calendar）を作って付けかえる
        foreach ($res as $r) {
            if ($r->kind === 'outside') {
                continue;
            }
            $bl = $this->materialsOnly ? [] : array_map(fn ($b) => [$b[0]->format('Y-m-d\TH:i:s'), $b[1]->format('Y-m-d\TH:i:s')], $blocked[$r->id] ?? []);
            // 稼働の型が付いた機械と、ふさぐ時間がある機械は、自分の稼働（calendar）を持つ
            $own = $r->work_pattern_id ? WorkCalendar::forMachine($r->id) : null;
            $want = $bl || $own ? 'wt-'.$r->id.'-'.substr(md5(json_encode([$bl, $own?->shifts()])), 0, 10) : self::CAL;
            if (($st['rescal'][$r->id] ?? self::CAL) === $want) {
                continue;
            }
            if ($want !== self::CAL && ! in_array($want, $st['cals'], true)) {
                $this->put('calendar', [['name' => $want, 'defaultvalue' => 0]]);
                $buckets($want, $own ?? $cal);
                foreach ($bl as [$f, $t]) {
                    $this->post('calendarbucket', ['calendar' => $want, 'value' => 0, 'priority' => 1, 'startdate' => $f, 'enddate' => $t]);
                }
                $st['cals'][] = $want;
            }
            $rr = $this->http()->put($this->url.'/api/input/resource/', [['name' => $this->resName($r), 'location' => self::LOC, 'available' => $want]]);
            if (! $rr->successful() || (int) $rr->json('updated') !== 1) {
                throw new RuntimeException('frePPLe の機械の稼働を付けかえられませんでした: '.mb_substr($rr->body(), 0, 300));
            }
            $st['rescal'][$r->id] = $want;
        }

        // 人・金型: 動かさない工程が使っている時間は、その分だけ上限を下げる（上限の calendar を作って付けかえる）。機械の順番まで決めるときだけ
        foreach ($this->materialsOnly ? [] : $sides as $t) {
            $capN = max(1, (int) $t->capacity);
            $pts = [];
            foreach ($sideBusy[$t->id] ?? [] as [$f, $to]) {
                if ($to->gt($now)) {
                    $pts[] = [max($f->getTimestamp(), $now->getTimestamp()), 1];
                    $pts[] = [$to->getTimestamp(), -1];
                }
            }
            usort($pts, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $segs = [];
            $n = 0;
            foreach ($pts as $i => [$ts, $d]) {
                $n += $d;
                $next = $pts[$i + 1][0] ?? null;
                if ($n > 0 && $next !== null && $next > $ts) {
                    $segs[] = [Carbon::createFromTimestamp($ts, $now->getTimezone())->format('Y-m-d\TH:i:s'), Carbon::createFromTimestamp($next, $now->getTimezone())->format('Y-m-d\TH:i:s'), max(0, $capN - $n)];
                }
            }
            $want = $segs ? 'sm-'.$t->id.'-'.substr(md5(json_encode([$capN, $segs])), 0, 10) : '';
            if (($st['sidecal'][$t->id] ?? '') === $want) {
                continue;
            }
            if ($want !== '' && ! in_array($want, $st['cals'], true)) {
                $this->put('calendar', [['name' => $want, 'defaultvalue' => $capN]]);
                foreach ($segs as [$f, $to, $v]) {
                    $this->post('calendarbucket', ['calendar' => $want, 'value' => $v, 'priority' => 1, 'startdate' => $f, 'enddate' => $to]);
                }
                $st['cals'][] = $want;
            }
            $rr = $this->http()->put($this->url.'/api/input/resource/', [['name' => 'side-'.$t->id, 'location' => self::LOC, 'maximum_calendar' => $want !== '' ? $want : null]]);
            if (! $rr->successful() || (int) $rr->json('updated') !== 1) {
                throw new RuntimeException('frePPLe の人・金型の上限を付けかえられませんでした: '.mb_substr($rr->body(), 0, 300));
            }
            $st['sidecal'][$t->id] = $want;
        }

        // 在庫: 変わった材料だけ。上書きは通らない（PATCH・PUT とも失敗・実測）ので、消して作り直す
        foreach ($mats as $m) {
            $onhand = round(max(0, $m->on_hand), 2);
            $old = $st['buffers'][$m->id] ?? null;
            if ($old && (float) $old['onhand'] === (float) $onhand) {
                continue;
            }
            if ($old) {
                $this->del('/api/input/buffer/'.$old['id'].'/');
            }
            $rr = $this->http()->post($this->url.'/api/input/buffer/', ['item' => $this->matName($m), 'location' => self::LOC, 'onhand' => $onhand]);
            $id = $rr->json('data.0.id');
            if (! $rr->successful() || ! $id) {
                throw new RuntimeException('frePPLe への登録に失敗しました（buffer）: '.mb_substr($rr->body(), 0, 300));
            }
            $st['buffers'][$m->id] = ['id' => $id, 'onhand' => $onhand];
        }

        // 受注ごとのまとまり（品目・工程の並び・工程・機械の割り当て・材料・受注）。前と違う受注だけ、消して入れ直す
        $resById = $res->keyBy('id');
        $bySeq = [];
        $seen = [];
        // 計画から外れたまとまり（完成・出荷・取り消し、ロットの分け方が変わった受注）は、先に消す（工程の名前が、入れ直す分と重なるため）
        foreach (array_keys($st['orders']) as $no) {
            if (empty($send[$no])) {
                $this->forget((string) $no, $st['orders'][$no]['seqs'], $st['orders'][$no]['base'] ?? (string) $no);
                unset($st['orders'][$no]);
                $this->sent['removed']++;
            }
        }
        $matDone = [];
        foreach ($units as $o) {
            $k = $ukey($o);
            if (empty($send[$k])) {
                continue;
            }
            $ops = $opres = $opmat = [];
            foreach (array_values($send[$k]) as $i => $s) {
                $name = $o->no.'/'.$s->seq;
                $bySeq[$name] = $s->id;
                $op = ['name' => $name, 'type' => 'time_per', 'location' => self::LOC, 'owner' => $k, 'priority' => $s->seq,
                    'duration' => $this->dur($s->setup_minutes * 60), 'duration_per' => $this->dur((float) $s->seconds_per_unit * (! $o->lotPart() && $s->lot_id && $s->lot && $o->quantity > 0 ? $s->lot->quantity / $o->quantity : 1))];   // 受注ごとに送るとき、ロットの工程は、ロットの数量の分だけ
                $notBefore = $this->later($i === 0 ? $fence[$k] : $now, $after[$s->id] ?? null);
                if (! $this->materialsOnly && $notBefore->gt($now)) {
                    // fence は稼働の時間で数えられる（暦の時間で渡すと、その分だけ遅くなる。frePPLe 10.0 で実測）
                    $op['fence'] = $this->dur(WorkCalendar::forMachine($s->resource_id)->between($now, $notBefore) * 60);
                }
                $ops[] = $op;
                if ($s->resource_id && isset($resById[$s->resource_id])) {
                    $opres[] = ['operation' => $name, 'resource' => $this->resName($resById[$s->resource_id]), 'quantity' => 1];
                }
                foreach ($this->materialsOnly ? [] : $s->sideIds() as $sid) {
                    if (isset($sides[$sid])) {
                        $opres[] = ['operation' => $name, 'resource' => 'side-'.$sid, 'quantity' => 1];
                    }
                }
            }
            // 材料は、送る最初の工程の始まりで使う（もう在庫から引いた分は送らない）
            foreach (isset($matDone[$o->id]) ? [] : $o->materials as $m) {   // ロットごとに送るときも、材料は受注で1回（最初に送るロットの、最初の工程）
                if (! $m->issued_at && $m->quantity > 0 && $o->quantity > 0 && isset($mats[$m->material_id])) {
                    $opmat[] = ['operation' => $o->no.'/'.$send[$k][0]->seq, 'item' => $this->matName($mats[$m->material_id]), 'quantity' => -round($m->quantity / $o->quantity, 6), 'type' => 'start'];
                }
            }
            $matDone[$o->id] = true;
            $demand = ['name' => $k, 'item' => $k, 'location' => self::LOC, 'customer' => 'customer', 'quantity' => $o->quantity,
                'due' => $o->deadline()->format('Y-m-d\TH:i:s'), 'priority' => $o->priority, 'status' => 'open'];
            $item = ['name' => $k, 'description' => mb_substr($o->item_name, 0, 200)];
            $hash = md5(json_encode([$item, $ops, $opres, $opmat, $demand]));
            $seen[$k] = true;
            if (($st['orders'][$k]['hash'] ?? null) === $hash) {
                continue;
            }
            if (isset($st['orders'][$k])) {
                $this->forget($k, $st['orders'][$k]['seqs'], $st['orders'][$k]['base'] ?? $k);
                unset($st['orders'][$k]);
            }
            $this->put('item', [$item]);
            $this->put('operation', [['name' => $k, 'type' => 'routing', 'item' => $k, 'location' => self::LOC]]);   // 工程の並び（親）を先に入れないと、工程（子）が入らない
            $this->put('operation', $ops);
            foreach ($opres as $r) {
                $this->post('operationresource', $r);   // まとめて送ると重複と誤って判定される（frePPLe 10.0 で実測）ので1件ずつ
            }
            foreach ($opmat as $r) {
                $this->post('operationmaterial', $r);
            }
            $this->put('demand', [$demand]);
            $st['orders'][$k] = ['hash' => $hash, 'seqs' => array_map(fn ($s) => $s->seq, $send[$k]), 'base' => $o->no];
            $this->sent['orders']++;
        }
        $st['arr'] = $this->arrivals($mats, $now, $st['arr']);
        Cache::forever(self::STATE, $st);
        if (! $bySeq) {
            return [];
        }

        $this->task('/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply');

        $out = [];
        foreach ($this->get('/api/input/workorder/?format=json') as $w) {
            $id = $bySeq[$w['operation'] ?? ''] ?? null;
            if ($id && ! empty($w['startdate']) && ! empty($w['enddate'])) {
                // 秒の端数は分にそろえる（始まりも終わりも切り上げ）。始まりだけ切り捨てると、前の工程の終わりと1分重なる
                $up = fn (Carbon $t) => $t->second > 0 ? $t->addMinute()->second(0) : $t;
                $out[$id] = [$up(Carbon::parse($w['startdate'], $now->getTimezone())), $up(Carbon::parse($w['enddate'], $now->getTimezone()))];
            }
        }
        if (! $out) {
            throw new RuntimeException('frePPLe から計画が返ってきませんでした。');
        }
        foreach ($this->get('/api/input/purchaseorder/?format=json') as $p) {
            $mid = $matByName[$p['item'] ?? ''] ?? null;
            if ($mid && ! empty($p['startdate']) && ! empty($p['enddate']) && (float) $p['quantity'] > 0) {
                $peg = [];
                foreach ((array) ($p['plan']['pegging'] ?? []) as $no => $q) {
                    $no = preg_replace('/#\d+$/', '', (string) $no);   // ロットごとに送った受注は、受注番号にまとめる
                    $peg[$no] = round(($peg[$no] ?? 0) + (float) $q, 2);
                }
                $this->supplies[] = [$mid, round((float) $p['quantity'], 2), Carbon::parse($p['startdate'], $now->getTimezone()), Carbon::parse($p['enddate'], $now->getTimezone()), $peg, (string) ($p['status'] ?? '')];
                if (($p['status'] ?? '') !== 'proposed') {
                    continue;
                }
                // 発注する日が休みの日なら、その前の稼働日にする（早く発注するぶんには困らない）。今日より前にはしない
                $orderAt = Carbon::parse($p['startdate'], $now->getTimezone());
                for ($i = 0; $i < 14 && ! $cal->isWorkday($orderAt) && $orderAt->copy()->subDay()->startOfDay()->gte($now->copy()->startOfDay()); $i++) {
                    $orderAt = $orderAt->copy()->subDay()->startOfDay()->addMinutes($cal->endMin());
                }
                $this->purchases[] = [$mid, round((float) $p['quantity'], 2), $orderAt, Carbon::parse($p['enddate'], $now->getTimezone()), $peg];
            }
        }
        if ($this->materialsOnly) {
            Cache::forever(self::STATE.'.result', ['sig' => $msig, 'supplies' => array_map(fn ($r) => [$r[0], $r[1], $r[2]->format('Y-m-d H:i:s'), $r[3]->format('Y-m-d H:i:s'), $r[4], $r[5]], $this->supplies)]);
        }
        return $out;
    }

    /** frePPLe 側の印（空にされたり、別の本体が使ったりすると変わる・無くなる） */
    private function marker(): ?string
    {
        $r = $this->http()->get($this->url.'/api/common/parameter/kfactorydesk.sync/?format=json');
        return $r->successful() ? (string) $r->json('value') : null;
    }

    /** 受注1件分を frePPLe から消す。品目を消すと受注と工程の並びも消えるが、工程（子）は残るので先に消す（実測） */
    private function forget(string $no, array $seqs, ?string $base = null): void
    {
        foreach ($seqs as $seq) {
            $this->del('/api/input/operation/'.rawurlencode(($base ?? $no).'/'.$seq).'/');
        }
        $this->del('/api/input/operation/'.rawurlencode($no).'/');
        $this->del('/api/input/item/'.rawurlencode($no).'/');
    }

    private function del(string $path): void
    {
        $r = $this->http()->delete($this->url.$path);
        if (! $r->successful() && $r->status() !== 404) {
            throw new RuntimeException("frePPLe から消せませんでした（{$path}・HTTP {$r->status()}）。");
        }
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
    private function arrivals(Collection $mats, Carbon $now, array $old): array
    {
        $csv = "reference,item,supplier,location,quantity,startdate,enddate,status\n";
        $refs = [];
        foreach (MaterialArrival::whereNull('received_at')->whereIn('material_id', $mats->keys())->orderBy('id')->get() as $a) {
            $m = $mats[$a->material_id];
            $due = $this->later($now->copy()->startOfDay(), Carbon::parse($a->due_date->toDateString().' 00:00'));   // 予定の日を過ぎた分は、今日入るものとして数える
            $csv .= implode(',', ['ARR-'.$a->id, $this->csv($this->matName($m)), $this->csv($this->supName($m)), self::LOC, $a->quantity,
                $due->copy()->subDays((int) $m->lead_days)->format('Y-m-d H:i:s'), $due->format('Y-m-d H:i:s'), 'confirmed'])."\n";
            $refs[] = 'ARR-'.$a->id;
        }
        $hash = md5($csv);
        if ($hash === $old['hash']) {
            return $old;   // 入荷の予定が前と同じなら、送らない（取り込みのタスクは 5 秒かかる）
        }
        foreach (array_diff($old['refs'], $refs) as $gone) {
            $this->del('/api/input/purchaseorder/'.rawurlencode($gone).'/');   // 受け入れた・消した入荷
        }
        $r = $this->auth()->timeout(120)
            ->attach('purchaseorder.csv', $csv, 'purchaseorder.csv')->post($this->url.'/execute/uploadtofolder/0/');
        if (! $r->successful() || ! str_contains($r->body(), 'OK')) {
            throw new RuntimeException('frePPLe へ入荷の予定を送れませんでした: '.mb_substr(strip_tags($r->body()), 0, 300));
        }
        if ($refs) {
            $this->task('/execute/api/importfromfolder/');
        }
        return ['hash' => $hash, 'refs' => $refs];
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

    private ?string $session = null;

    private int $sessionAt = 0;

    private ?string $csrf = null;

    private function http()
    {
        return $this->auth()->acceptJson()->asJson()->timeout(120);
    }

    /** frePPLe の SECRET_KEY が設定にあれば、署名つきのトークン（JWT・HS256）で入り、セッションで通す。無ければユーザーとパスワード */
    private function auth()
    {
        $secret = (string) config('kfactorydesk.frepple.secret');
        if ($secret === '') {
            return Http::withBasicAuth((string) config('kfactorydesk.frepple.user'), (string) config('kfactorydesk.frepple.password'));
        }
        // トークンで通すのは最初の1回だけ。返ってきたセッションのクッキーで、あとの要求を通す。
        // トークンを毎回付けると、frePPLe は要求のたびにログインとして扱い、裏でシナリオごとの接続を開く。
        // 要求が続くと PostgreSQL の接続が上限に届き、計画が空で返る（2026-12-29 実測: 全部送り直しで 300 近くまで増えた）。
        // セッションは5分ごとに取り直す（トークンは取り直すたびに作るので、長い計画でも期限が切れない）。
        $this->csrf ??= bin2hex(random_bytes(16));
        if ($this->session === null || time() - $this->sessionAt > 300) {
            $b = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $head = $b(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])).'.'.$b(json_encode(['exp' => time() + 600, 'user' => (string) config('kfactorydesk.frepple.user')]));
            $jwt = $head.'.'.$b(hash_hmac('sha256', $head, $secret, true));
            $r = Http::withToken($jwt)->acceptJson()->timeout(30)->get($this->url.'/api/common/parameter/?format=json&name=currentdate');
            $sid = null;
            foreach ($r->cookies()->toArray() as $c) {
                if (($c['Name'] ?? '') === 'sessionid') {
                    $sid = (string) $c['Value'];
                }
            }
            if (! $r->successful() || ! $sid) {
                throw new RuntimeException('frePPLe に入れませんでした（HTTP '.$r->status().'）。KFACTORYDESK_FREPPLE_SECRET と KFACTORYDESK_FREPPLE_USER を確かめてください。');
            }
            $this->session = $sid;
            $this->sessionAt = time();
        }
        // 書き込みには CSRF の印が要る（無いと「CSRF cookie not set」）。同じ値をクッキーとヘッダーに入れる
        return Http::withHeaders(['Cookie' => 'sessionid='.$this->session.'; csrftoken='.$this->csrf, 'X-CSRFToken' => $this->csrf]);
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
    private function task(string $path, int $try = 0): void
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
            if ($st === 'Failed' && $try < 2 && str_contains((string) ($s['message'] ?? ''), 'Invalid task identifier')) {
                // frePPLe の受付が、前のタスクの片付けと重なったときに出る（2026-12-29 実測。少し待って出し直すと通る）
                sleep(3);
                $this->task($path, $try + 1);
                return;
            }
            if ($st === 'Failed' || $st === 'Canceled') {
                throw new RuntimeException('frePPLe のタスクが失敗しました: '.mb_substr((string) ($s['message'] ?? ''), 0, 300));
            }
        }
        throw new RuntimeException('frePPLe のタスクが2分たっても終わりません。');
    }
}
