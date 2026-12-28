<?php

namespace App\Services;

use App\Models\Material;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * frePPLe＋OR-Tools（2026-12-29）。主のエンジン。
 *  1. frePPLe が、材料の在庫・入荷の予定・仕入先の日数から、「どの受注が、どの在庫・入荷・発注の案を使うか」を決める
 *  2. そこから、受注ごとの「材料がそろう時刻」を出す。入荷の予定を使う受注は入る日、発注の案を使う受注は「いま発注したら入る日」
 *  3. OR-Tools が、その時刻より前には着手させない条件で、機械ごとの順番を決める（なるべく動かさない／段取りを減らす・使える機械から選ぶ）
 *  4. 発注の案の日付を、決まった計画に合わせ直す（その材料を使う最初の工程に間に合う日に入る → そこから日数を引いた日までに発注）
 * frePPLe は材料だけを見る（FreppleEngine::$materialsOnly）。送る中身が前と同じなら frePPLe の計画は走らせないので、手で動かしたあとの組み直しは OR-Tools の時間だけで済む。
 */
class ComboEngine
{
    public string $mode = 'keep';

    public array $purchases = [];

    public array $stats = [];

    /** @return array<int, array{0: Carbon, 1: Carbon, 2?: ?int}> */
    public function plan(Collection $orders, Carbon $now): array
    {
        $cal = new WorkCalendar();
        $f = app(FreppleEngine::class);
        $f->materialsOnly = true;
        $f->plan($orders, $now);
        $mats = Material::all()->keyBy('id');
        $byNo = $orders->keyBy('no');

        // 受注ごとの、材料がそろう時刻
        $ready = [];
        foreach ($f->supplies as [$mid, $qty, $start, $end, $peg, $status]) {
            // 発注の案は、きょう発注したら、日数のあとの次の朝にそろうと見る（同じ日のうちは、組み直すたびに動かない）
            $at = $status === 'proposed' ? $cal->align($now->copy()->addDays((int) ($mats[$mid]->lead_days ?? 0) + 1)->startOfDay()) : $cal->align($end->copy());
            foreach ($peg as $no => $q) {
                if (isset($byNo[$no]) && $at->gt($now)) {
                    $id = $byNo[$no]->id;
                    $ready[$id] = isset($ready[$id]) && $ready[$id]->gt($at) ? $ready[$id] : $at->copy();
                }
            }
        }

        $o = app(OrtoolsEngine::class);
        $o->mode = $this->mode;
        $o->materialReady = $ready;
        $plan = $o->plan($orders, $now);
        $this->stats = $o->stats + ['frepple_reused' => $f->reused];

        // 発注の案: その材料を使う受注の、最初に動かす工程の始まりに間に合うように入る
        $firstStart = [];
        foreach ($orders as $ord) {
            foreach ($ord->steps as $s) {   // ロットに分けた受注は、一番早いロットの始まり
                if (isset($plan[$s->id]) && (! isset($firstStart[$ord->no]) || $plan[$s->id][0]->lt($firstStart[$ord->no]))) {
                    $firstStart[$ord->no] = $plan[$s->id][0];
                }
            }
        }
        $this->purchases = [];
        foreach ($f->supplies as [$mid, $qty, $start, $end, $peg, $status]) {
            if ($status !== 'proposed') {
                continue;
            }
            $lead = (int) ($mats[$mid]->lead_days ?? 0);
            $need = null;
            foreach ($peg as $no => $q) {
                if (isset($firstStart[$no]) && (! $need || $firstStart[$no]->lt($need))) {
                    $need = $firstStart[$no]->copy();
                }
            }
            $arrive = $need ?? $end;
            $orderAt = $arrive->copy()->subDays($lead);
            for ($i = 0; $i < 14 && ! $cal->isWorkday($orderAt) && $orderAt->copy()->subDay()->startOfDay()->gte($now->copy()->startOfDay()); $i++) {
                $orderAt = $orderAt->copy()->subDay()->startOfDay()->addMinutes($cal->endMin());
            }
            if ($orderAt->lt($now)) {
                $orderAt = $now->copy();
            }
            $this->purchases[] = [$mid, $qty, $orderAt, $arrive, $peg];
        }
        return $plan;
    }
}
