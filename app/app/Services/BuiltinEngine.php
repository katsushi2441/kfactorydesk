<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStep;
use App\Models\SideResource;
use App\Models\Machine;
use App\Models\ResourceStop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 内蔵の計画のエンジン（前詰め・有限能力）。frePPLe を入れなくても、これだけで組み直せる。
 *  - 受注を、優先度 → 期限（出荷予定日か納期）→ 受注番号 の順に取り上げる
 *  - 工程は順番どおり。前の工程が終わってから、機械が空く一番早い時刻に置く
 *  - 機械は同時に1件。止める時間（故障・点検）には置かない。その機械の稼働の時間（稼働の型）の外には置かない
 *  - 着手・完了・確定の工程は動かさず、その時間は機械をふさぐ
 *  - 人・金型は、同時に使える数を超えて重ねない
 *  - ロットに分けた受注は、ロットごとに1件として扱う（期限はロットの出荷予定日）
 * 段取りを減らす並べ方（同じ品種を続ける）はしない。
 */
class BuiltinEngine
{
    /** @return array<int, array{0: Carbon, 1: Carbon}> 工程の id => [開始, 終了]（動かす工程だけ） */
    public function plan(Collection $orders, Carbon $now): array
    {
        $cal = new WorkCalendar();
        $busy = [];   // resource_id => [[開始, 終了], …]（秒）
        foreach (ResourceStop::where('to_at', '>', $now)->get() as $st) {
            $busy[$st->resource_id][] = [$st->from_at->getTimestamp(), $st->to_at->getTimestamp()];
        }
        $outside = Machine::where('kind', 'outside')->pluck('id')->flip();
        $active = Machine::where('active', true)->pluck('id')->flip();

        $orders = Order::chains($orders);
        $cap = SideResource::where('active', true)->pluck('capacity', 'id');
        $sbusy = [];   // 人・金型の id => [[開始, 終了], …]（秒）

        // 動かさない工程が機械をふさぐ時間
        foreach ($orders as $o) {
            foreach ($o->steps as $s) {
                if (! $s->isFixed() || $s->status === 'done' || ! $s->resource_id) {
                    continue;
                }
                $from = ($s->actual_start ?? $s->plan_start ?? $now)->getTimestamp();
                $to = $s->status === 'started'
                    ? max($now->getTimestamp(), ($s->plan_end ?? WorkCalendar::forMachine($s->resource_id)->add($s->actual_start ?? $now, $s->minutes()))->getTimestamp())
                    : ($s->plan_end?->getTimestamp() ?? $from);
                if ($to > $from) {
                    $busy[$s->resource_id][] = [$from, $to];
                    foreach ($s->sideIds() as $sid) {
                        $sbusy[$sid][] = [$from, $to];
                    }
                }
            }
        }

        $sorted = $orders->sortBy(fn ($o) => sprintf('%02d|%s|%s', $o->priority, $o->deadline()->format('YmdHi'), $o->no))->values();
        $out = [];
        foreach ($sorted as $o) {
            $ready = $now->copy();   // この受注で、次の工程を始められる時刻
            foreach ($o->steps as $s) {
                /** @var OrderStep $s */
                if ($s->status === 'done') {
                    $ready = $this->later($ready, $s->actual_end ?? $s->plan_end);
                    continue;
                }
                if ($s->isFixed()) {
                    $end = $s->status === 'started'
                        ? $this->later($now, $s->plan_end ?? WorkCalendar::forMachine($s->resource_id)->add($s->actual_start ?? $now, $s->minutes()))
                        : ($s->plan_end ?? $ready);
                    $ready = $this->later($ready, $end);
                    continue;
                }
                $isOut = $s->resource_id && $outside->has($s->resource_id);
                $sides = [];
                foreach ($s->sideIds() as $sid) {
                    if ($cap->has($sid)) {
                        $sides[] = [$sbusy[$sid] ?? [], max(1, (int) $cap[$sid])];
                    }
                }
                [$st, $en] = $this->fit(WorkCalendar::forMachine($s->resource_id), $busy[$s->resource_id] ?? [], $sides, $ready, $s->minutes(), $isOut);   // 機械ごとの稼働の時間で置く
                $use = $s->resource_id;
                // 使える機械が2台以上あれば、一番早く終わる機械にする（同じなら、いまの機械のまま）
                foreach ($isOut ? [] : array_slice($s->candidates(), 1) as $rid) {
                    if ($outside->has($rid) || ! $active->has($rid)) {
                        continue;
                    }
                    [$st2, $en2] = $this->fit(WorkCalendar::forMachine($rid), $busy[$rid] ?? [], $sides, $ready, $s->minutes(), false);
                    if ($en2->lt($en)) {
                        [$st, $en, $use] = [$st2, $en2, $rid];
                    }
                }
                if ($isOut && $s->pickup_date) {   // 外注は、引取日の始業までは戻ってこない
                    $pick = $cal->align(Carbon::parse($s->pickup_date->toDateString().' 00:00'));
                    $en = $this->later($en, $pick);
                }
                if ($use && ! $isOut) {
                    $busy[$use][] = [$st->getTimestamp(), $en->getTimestamp()];
                }
                foreach ($s->sideIds() as $sid) {
                    $sbusy[$sid][] = [$st->getTimestamp(), $en->getTimestamp()];
                }
                $out[$s->id] = [$st, $en, $use];
                $ready = $en->copy();
            }
        }
        return $out;
    }

    private function later(Carbon $a, ?Carbon $b): Carbon { return $b && $b->gt($a) ? $b->copy() : $a->copy(); }

    /** 機械が空いていて、人・金型も足りる、一番早い時刻を探す。$sides は [[ふさがっている時間の一覧, 同時に使える数], …] */
    private function fit(WorkCalendar $cal, array $busy, array $sides, Carbon $from, int $minutes, bool $outside): array
    {
        for ($i = 0; $i < 500; $i++) {
            [$st, $en] = $this->place($cal, $busy, $from, $minutes, $outside);
            $next = null;
            foreach ($sides as [$list, $capacity]) {
                $hits = array_filter($list, fn ($b) => $b[0] < $en->getTimestamp() && $b[1] > $st->getTimestamp());
                if (count($hits) >= $capacity) {
                    $free = min(array_column($hits, 1));   // 重なっているうち、一番早く空く時刻
                    $next = $next === null ? $free : max($next, $free);
                }
            }
            if ($next === null) {
                return [$st, $en];
            }
            $from = Carbon::createFromTimestamp($next, $st->getTimezone());
        }
        return [$st, $en];
    }

    /** 機械の空きの中で、一番早く置ける時刻を探す。外注先は能力を数えない（何件でも同時に出せる） */
    private function place(WorkCalendar $cal, array $busy, Carbon $from, int $minutes, bool $outside): array
    {
        $st = $cal->align($from);
        if ($outside) {
            return [$st, $cal->add($st, $minutes)];
        }
        usort($busy, fn ($a, $b) => $a[0] <=> $b[0]);
        for ($i = 0; $i < 5000; $i++) {
            $en = $cal->add($st, $minutes);
            $hit = null;
            foreach ($busy as [$bs, $be]) {
                if ($bs < $en->getTimestamp() && $be > $st->getTimestamp()) {
                    $hit = $be;
                    break;
                }
            }
            if ($hit === null) {
                return [$st, $en];
            }
            $st = $cal->align(Carbon::createFromTimestamp($hit, $st->getTimezone()));
        }
        return [$st, $cal->add($st, $minutes)];
    }
}
