<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\Order;
use App\Models\SideResource;
use App\Models\ResourceStop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OR-Tools（Google・Apache 2.0）の計画ソルバー（solver/ の小さなサービス）に、組み直しを解かせる。
 *  - keep: 前の計画からなるべく動かさない（機械が止まった・受注が増えた、のときに、当たる所だけを動かす）
 *  - pack: 段取りを減らすように並べ直す（同じ「段取りの組」を同じ機械で続ける）
 * どちらも、期限に遅れないことをいちばん重く見る。着手・完了・確定の工程は動かさない（内蔵のエンジンと同じ決まり）。
 * 時刻は「いまからの分」で渡す。稼働している時間の一覧を、稼働の型ごとに付けて渡す（機械ごとに稼働が違ってよい）。材料は見ない。
 */
class OrtoolsEngine
{
    public string $mode = 'keep';

    /** 受注の id => 材料がそろう時刻（frePPLe＋OR-Tools の組み合わせのとき。最初に動かす工程を、これより前に置かない） */
    public array $materialReady = [];

    /** ソルバーに渡した中身（確かめ用） */
    public array $payload = [];

    /** 解いたあとの数（段取りの合計など） */
    public array $stats = [];

    /** @return array<int, array{0: Carbon, 1: Carbon}> */
    public function plan(Collection $orders, Carbon $now): array
    {
        $url = (string) config('kfactorydesk.ortools.url');
        if ($url === '') {
            throw new RuntimeException('OR-Tools のソルバーの場所（KFACTORYDESK_ORTOOLS_URL）が決まっていません。');
        }
        $cal = new WorkCalendar();
        $machines = Machine::where('active', true)->get()->keyBy('id');
        // 稼働の型（型が無い機械は、工場の決まった稼働）
        $cals = ['0' => $cal];
        foreach ($machines as $m) {
            if ($m->work_pattern_id) {
                $cals['p'.$m->work_pattern_id] ??= WorkCalendar::forMachine($m->id);
            }
        }
        // 全部の機械が同じ稼働なら、「稼働の分」（稼働している時間だけを数えた分）で渡す。夜や休みが軸から消えるので、速く解ける（見本で 0.05秒。時刻のままだと 1.5秒）。
        // 稼働が機械ごとに違うときは、時刻（いまからの分）で渡し、稼働している時間の一覧を付ける
        $single = count($cals) === 1;
        $base = $single ? $cal->align($now) : $now->copy()->second(0);
        $at = fn (?Carbon $t) => $t && $t->gt($base) ? ($single ? $cal->between($base, $t) : intdiv($t->getTimestamp() - $base->getTimestamp() + 59, 60)) : 0;   // 秒の端数は切り上げ
        $last = $base->copy();   // 渡す時刻のうち、一番先のもの（稼働の一覧を、どこまで作るかを決める）
        $work = 60;              // 動かす工程の時間の合計

        $blocks = [];
        foreach (ResourceStop::where('to_at', '>', $now)->get() as $st) {
            $blocks[$st->resource_id][] = [$at($st->from_at), $at($st->to_at)];
            $last = $this->later($last, $st->to_at);
        }
        $sides = SideResource::where('active', true)->get()->keyBy('id');
        $sblocks = [];   // 人・金型の id => 動かさない工程が使う時間
        $payload = [];
        foreach (Order::chains($orders) as $o) {   // ロットに分けた受注は、ロットごとに1件
            $oid = $o->id.(($lot = $o->lotPart()) ? 'L'.$lot->lot_no : '');
            $ready = $now->copy();
            $pick = null;
            $steps = [];
            $mat = $this->materialReady[$o->id] ?? null;
            foreach ($o->steps as $s) {
                $isOut = $s->resource_id && ($machines[$s->resource_id]->kind ?? '') === 'outside';
                if ($s->status === 'done') {
                    $ready = $this->later($ready, $s->actual_end ?? $s->plan_end);
                } elseif ($s->isFixed()) {
                    $from = $s->actual_start ?? $s->plan_start ?? $now;
                    $to = $s->status === 'started' ? $this->later($now, $s->plan_end ?? WorkCalendar::forMachine($s->resource_id)->add($from, $s->minutes())) : ($s->plan_end ?? $from);
                    $last = $this->later($last, $to);
                    if ($s->resource_id && ! $isOut && $to->gt($from)) {
                        $blocks[$s->resource_id][] = [$at($from), $at($to)];
                    }
                    foreach ($s->sideIds() as $sid) {
                        $sblocks[$sid][] = [$at($from), $at($to)];
                    }
                    if ($steps) {
                        // 動かさない工程より前の工程は、その工程が始まるまでに終わらせる（別のまとまりとして渡す）
                        $payload[] = ['id' => $oid.'-'.$s->seq, 'deadline' => $at($from), 'priority' => (int) $o->priority, 'weight' => 10, 'ready' => $at($ready), 'steps' => $steps];   // 受注の期限より重く見る
                        $steps = [];
                    }
                    $ready = $this->later($ready, $to);
                } else {
                    $setup = (int) $s->setup_minutes;
                    $run = max(1, $s->minutes() - $setup);
                    $work += $setup + $run;
                    $last = $this->later($last, $s->plan_start);
                    $steps[] = ['id' => $s->id, 'machine' => $s->resource_id && isset($machines[$s->resource_id]) ? $s->resource_id : null,
                        'machines' => $isOut ? null : array_values(array_filter($s->candidates(), fn ($id) => isset($machines[$id]) && $machines[$id]->kind !== 'outside')),
                        'tools' => array_values(array_filter($s->sideIds(), fn ($id) => isset($sides[$id]))),
                        'run' => $run, 'setup' => $setup,
                        'setup_same' => $s->setup_key !== null && $s->setup_key !== '' && $s->setup_minutes_same !== null ? min($setup, (int) $s->setup_minutes_same) : null,
                        'key' => $s->setup_key ?: null, 'not_before' => max($pick ? $at($pick) : 0, $mat ? $at($mat) : 0),
                        'prev' => $s->plan_start ? $at($s->plan_start) : null];
                    $mat = null;   // 材料は、最初に動かす工程の始まりで使う
                }
                // 外注は、引取日の始業までは戻ってこない（次の工程はそれより前に置かない）
                $pick = $s->status !== 'done' && $isOut && $s->pickup_date ? $cal->align(Carbon::parse($s->pickup_date->toDateString().' 00:00')) : null;
            }
            $last = $this->later($this->later($this->later($last, $o->deadline()), $this->materialReady[$o->id] ?? null), $pick);
            if ($steps) {
                $payload[] = ['id' => $oid, 'deadline' => $at($o->deadline()), 'priority' => (int) $o->priority, 'ready' => $at($ready), 'steps' => $steps];
            }
        }
        if (! $payload) {
            return [];
        }
        // 稼働している時間の一覧（稼働の型ごと。型が無い機械は、工場の決まった稼働）。全部の工程を一番先のあとに並べても入るところまで作る
        $calendars = [];
        foreach ($cals as $k => $c) {
            $calendars[$k] = $single ? [[0, $at($c->add($last, $work)) + 60]] : array_map(fn ($sg) => [$at($sg[0]), $at($sg[1])], $c->segments($base, $c->add($last, $work)));
        }
        $ms = [];
        foreach ($machines as $m) {
            $ms[] = ['id' => $m->id, 'finite' => $m->kind !== 'outside', 'cal' => $m->work_pattern_id ? 'p'.$m->work_pattern_id : '0', 'blocks' => array_values(array_filter($blocks[$m->id] ?? [], fn ($b) => $b[1] > $b[0]))];
        }
        $ts = [];
        foreach ($sides as $t) {
            $ts[] = ['id' => $t->id, 'capacity' => max(1, (int) $t->capacity), 'blocks' => array_values(array_filter($sblocks[$t->id] ?? [], fn ($b) => $b[1] > $b[0]))];
        }
        $limit = max(2, min(60, (int) config('kfactorydesk.ortools.seconds', 15)));
        $req = Http::acceptJson()->asJson()->timeout($limit + 30);
        if (($tk = (string) config('kfactorydesk.ortools.token')) !== '') {
            $req = $req->withToken($tk);
        }
        $this->payload = ['mode' => $this->mode, 'time_limit' => $limit, 'quiet' => (float) config('kfactorydesk.ortools.quiet', 3) * ($this->mode === 'pack' ? 2 : 1), 'calendars' => $calendars, 'default_cal' => '0', 'machines' => $ms, 'tools' => $ts, 'orders' => $payload];
        $r = $req->post($url.'/solve', $this->payload);
        if (! $r->successful()) {
            throw new RuntimeException('OR-Tools のソルバーが計画を返しませんでした（HTTP '.$r->status().'）: '.mb_substr((string) ($r->json('error') ?? $r->body()), 0, 300));
        }
        $this->stats = (array) $r->json('stats') + ['status' => $r->json('status')];
        $out = [];
        foreach ((array) $r->json('steps') as $id => $row) {
            if ($single) {
                $st = $cal->align($cal->add($base, (int) $row[0]));
                $out[(int) $id] = [$st, $this->later($st, $cal->add($base, (int) $row[1])), isset($row[3]) ? (int) $row[3] : null];
            } else {
                $out[(int) $id] = [$base->copy()->addMinutes((int) $row[0]), $base->copy()->addMinutes((int) $row[1]), isset($row[3]) ? (int) $row[3] : null];
            }
        }
        return $out;
    }

    public function ping(): string
    {
        $r = Http::timeout(4)->withToken((string) config('kfactorydesk.ortools.token'))->get(config('kfactorydesk.ortools.url').'/health');
        if ($r->status() === 401) {
            throw new RuntimeException('OR-Tools のソルバーの合言葉が合いません（KFACTORYDESK_ORTOOLS_TOKEN と、ソルバーの SOLVER_TOKEN）。');
        }
        if (! $r->successful()) {
            throw new RuntimeException('OR-Tools のソルバーにつながりません（HTTP '.$r->status().'）。');
        }
        return 'OR-Tools のソルバーにつながりました。';
    }

    private function later(Carbon $a, ?Carbon $b): Carbon { return $b && $b->gt($a) ? $b->copy() : $a->copy(); }
}
