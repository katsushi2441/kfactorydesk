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
 * 時間は「稼働の分」（いまから、稼働している時間だけを数えた分）に直して渡し、返ってきた分を時刻に戻す。材料は見ない。
 */
class OrtoolsEngine
{
    public string $mode = 'keep';

    /** 受注の id => 材料がそろう時刻（frePPLe＋OR-Tools の組み合わせのとき。最初に動かす工程を、これより前に置かない） */
    public array $materialReady = [];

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
        $base = $cal->align($now);
        $at = fn (?Carbon $t) => $t && $t->gt($base) ? $cal->between($base, $t) : 0;

        $blocks = [];
        foreach (ResourceStop::where('to_at', '>', $now)->get() as $st) {
            $blocks[$st->resource_id][] = [$at($st->from_at), $at($st->to_at)];
        }
        $machines = Machine::where('active', true)->get()->keyBy('id');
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
                    $to = $s->status === 'started' ? $this->later($now, $s->plan_end ?? $cal->add($from, $s->minutes())) : ($s->plan_end ?? $from);
                    if ($s->resource_id && ! $isOut && $to->gt($from)) {
                        $blocks[$s->resource_id][] = [$at($from), $at($to)];
                    }
                    foreach ($s->sideIds() as $sid) {
                        $sblocks[$sid][] = [$at($from), $at($to)];
                    }
                    if ($steps) {
                        // 動かさない工程より前の工程は、その工程が始まるまでに終わらせる（別のまとまりとして渡す）
                        $payload[] = ['id' => $oid.'-'.$s->seq, 'deadline' => $at($from), 'priority' => (int) $o->priority, 'ready' => $at($ready), 'steps' => $steps];
                        $steps = [];
                    }
                    $ready = $this->later($ready, $to);
                } else {
                    $setup = (int) $s->setup_minutes;
                    $run = max(1, $s->minutes() - $setup);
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
            if ($steps) {
                $payload[] = ['id' => $oid, 'deadline' => $at($o->deadline()), 'priority' => (int) $o->priority, 'ready' => $at($ready), 'steps' => $steps];
            }
        }
        if (! $payload) {
            return [];
        }
        $ms = [];
        foreach ($machines as $m) {
            $ms[] = ['id' => $m->id, 'finite' => $m->kind !== 'outside', 'blocks' => array_values(array_filter($blocks[$m->id] ?? [], fn ($b) => $b[1] > $b[0]))];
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
        $r = $req->post($url.'/solve', ['mode' => $this->mode, 'time_limit' => $limit, 'quiet' => (float) config('kfactorydesk.ortools.quiet', 3) * ($this->mode === 'pack' ? 2 : 1), 'machines' => $ms, 'tools' => $ts, 'orders' => $payload]);
        if (! $r->successful()) {
            throw new RuntimeException('OR-Tools のソルバーが計画を返しませんでした（HTTP '.$r->status().'）: '.mb_substr((string) ($r->json('error') ?? $r->body()), 0, 300));
        }
        $this->stats = (array) $r->json('stats') + ['status' => $r->json('status')];
        $out = [];
        foreach ((array) $r->json('steps') as $id => $row) {
            $st = $cal->align($cal->add($base, (int) $row[0]));
            $out[(int) $id] = [$st, $this->later($st, $cal->add($base, (int) $row[1])), isset($row[3]) ? (int) $row[3] : null];
        }
        return $out;
    }

    public function ping(): string
    {
        $r = Http::timeout(4)->get(config('kfactorydesk.ortools.url').'/health');
        if (! $r->successful()) {
            throw new RuntimeException('OR-Tools のソルバーにつながりません（HTTP '.$r->status().'）。');
        }
        return 'OR-Tools のソルバーにつながりました。';
    }

    private function later(Carbon $a, ?Carbon $b): Carbon { return $b && $b->gt($a) ? $b->copy() : $a->copy(); }
}
