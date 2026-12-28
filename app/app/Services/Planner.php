<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Machine;
use App\Models\MaterialPlan;
use App\Models\Order;
use App\Models\OrderStep;
use App\Models\PlanChange;
use App\Models\PlanRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 計画の組み直し。
 *  1. いまの計画（工程ごとの開始・終了）を控える
 *  2. エンジン（内蔵か frePPLe）に、動かしてよい工程の時刻を出させる。着手・完了・確定の工程は動かさない
 *  3. 新しい時刻を入れ、動いた工程を plan_changes に残す（前と後）
 * 何が動いたかを必ず残すので、組み直しのたびに「どの指示がどうずれたか」を画面で見られる。
 */
class Planner
{
    public function engineName(): string
    {
        $e = (string) config('kfactorydesk.engine');
        return in_array($e, ['frepple', 'ortools', 'frepple_ortools'], true) ? $e : 'builtin';
    }

    /**
     * いま選べるエンジン（内蔵はいつも。frePPLe と OR-Tools は、場所が設定してあって、つながるときだけ）。
     * つながるかは 30 秒おぼえておく（窓を開くたびに待たせない）。
     *
     * @return array<string, string> エンジン => 表示名
     */
    public function engines(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('kfactorydesk.engines', 30, function () {
            $out = ['builtin' => PlanRun::ENGINES['builtin']];
            $ok = [];
            foreach (['ortools' => OrtoolsEngine::class, 'frepple' => FreppleEngine::class] as $k => $cls) {
                if ((string) config("kfactorydesk.{$k}.url") === '') {
                    continue;
                }
                try {
                    app($cls)->ping();
                    $ok[$k] = true;
                } catch (\Throwable) {
                    // つながらないエンジンは選ばせない
                }
            }
            foreach (['frepple_ortools' => isset($ok['ortools'], $ok['frepple']), 'ortools' => isset($ok['ortools']), 'frepple' => isset($ok['frepple'])] as $k => $can) {
                if ($can) {
                    $out[$k] = PlanRun::ENGINES[$k];
                }
            }
            return $out;
        });
    }

    /** 組み直しは同時に1つだけ（frePPLe は中身を空にして送り直すので、重なると壊れる。記録の前後もずれる） */
    public function replan(?string $reason = null, ?User $by = null, ?Carbon $now = null, ?string $mode = null, ?string $engine = null): PlanRun
    {
        @set_time_limit(300);   // frePPLe は1分ほどかかる
        $lock = \Illuminate\Support\Facades\Cache::lock('kfactorydesk.replan', 300);
        if (! $lock->get()) {
            $e = in_array($engine, array_keys(PlanRun::ENGINES), true) ? $engine : $this->engineName();
            return PlanRun::create(['at' => now(), 'user_id' => $by?->id, 'user_name' => $by?->name, 'engine' => $e, 'reason' => $reason, 'status' => 'failed',
                'message' => 'ほかの人が組み直しているところです。少し待ってから、もう一度押してください。']);
        }
        try {
            return $this->run($reason, $by, $now, $mode, $engine);
        } finally {
            $lock->release();
        }
    }

    private function run(?string $reason, ?User $by, ?Carbon $now, ?string $mode, ?string $engine): PlanRun
    {
        $now = ($now ?? now())->copy()->second(0);
        $engine = in_array($engine, array_keys(PlanRun::ENGINES), true) ? $engine : $this->engineName();
        $orders = Order::with(['steps.resource', 'steps.order', 'steps.lot', 'materials', 'lots', 'packages'])->whereIn('status', ['open', 'making'])->get();
        $before = [];
        foreach ($orders as $o) {
            foreach ($o->steps as $s) {
                $before[$s->id] = [$s->plan_start?->copy(), $s->plan_end?->copy(), $s->resource_id];
            }
        }
        $mode = in_array($engine, ['ortools', 'frepple_ortools'], true) ? ($mode === 'pack' ? 'pack' : 'keep') : null;
        $note = null;
        try {
            $eng = match ($engine) { 'frepple' => app(FreppleEngine::class), 'ortools' => app(OrtoolsEngine::class), 'frepple_ortools' => app(ComboEngine::class), default => app(BuiltinEngine::class) };
            if ($mode !== null) {
                $eng->mode = $mode;
            }
            try {
                $plan = $eng->plan($orders, $now);
            } catch (\Throwable $e) {
                if ($engine === 'builtin' || ! config('kfactorydesk.engine_fallback')) {
                    throw $e;
                }
                // つながらないときは内蔵で組む（何で組んだか・なぜかを記録に残す）
                $note = PlanRun::ENGINES[$engine].' で組めなかったので、内蔵のエンジンで組みました: '.mb_substr($e->getMessage(), 0, 300);
                $engine = 'builtin';
                $mode = null;
                $eng = app(BuiltinEngine::class);
                $plan = $eng->plan($orders, $now);
            }
            $purchases = $eng->purchases ?? [];
            $stats = $eng->stats ?? [];
        } catch (\Throwable $e) {
            return PlanRun::create(['at' => now(), 'user_id' => $by?->id, 'user_name' => $by?->name, 'engine' => $engine, 'reason' => $reason,
                'status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000)]);
        }

        return DB::transaction(function () use ($orders, $plan, $purchases, $stats, $note, $mode, $before, $engine, $reason, $by) {
            $run = PlanRun::create(['at' => now(), 'user_id' => $by?->id, 'user_name' => $by?->name, 'engine' => $engine, 'reason' => $reason, 'status' => 'done', 'message' => $note,
                'mode' => $mode, 'setup_minutes' => $stats['setup_minutes'] ?? null, 'setup_minutes_full' => $stats['setup_minutes_full'] ?? null]);
            $total = 0;
            $moved = 0;
            foreach ($orders as $o) {
                foreach ($o->steps as $s) {
                    $total++;
                    if (! isset($plan[$s->id])) {
                        continue;   // 動かさない工程（着手・完了・確定）と、エンジンが置けなかった工程
                    }
                    [$ns, $ne] = $plan[$s->id];
                    [$bs, $be, $br] = $before[$s->id];
                    $nr = ($plan[$s->id][2] ?? null) ?: $br;   // エンジンが選んだ機械（使える機械が2台以上のとき）
                    if (($bs?->getTimestamp() !== $ns->getTimestamp()) || ($be?->getTimestamp() !== $ne->getTimestamp()) || $nr !== $br) {
                        $s->update(['plan_start' => $ns, 'plan_end' => $ne, 'resource_id' => $nr]);
                        PlanChange::create(['plan_run_id' => $run->id, 'order_step_id' => $s->id, 'before_start' => $bs, 'before_end' => $be, 'after_start' => $ns, 'after_end' => $ne,
                            'before_resource_id' => $nr !== $br ? $br : null, 'after_resource_id' => $nr !== $br ? $nr : null]);
                        $moved++;
                    }
                }
            }
            foreach ($purchases as [$mid, $qty, $orderAt, $arriveAt, $peg]) {
                MaterialPlan::create(['plan_run_id' => $run->id, 'material_id' => $mid, 'quantity' => $qty, 'order_at' => $orderAt, 'arrive_at' => $arriveAt, 'orders' => $peg]);
            }
            $late = Order::with('steps')->whereIn('status', ['open', 'making'])->get()->filter(fn (Order $o) => $o->isLate())->count();
            $run->update(['steps_total' => $total, 'steps_moved' => $moved, 'orders_late' => $late]);
            // 確定の工程より前の工程が、確定の工程の始まりに間に合っていないときは、知らせを残す（どのエンジンでも見る）
            $warn = [];
            foreach (Order::chains($orders) as $o) {
                $prev = null;
                foreach ($o->steps as $s) {
                    if ($s->status === 'done') {
                        continue;
                    }
                    if ($prev && $s->locked && $s->status === 'todo' && $s->plan_start && $prev->plan_end && $prev->plan_end->gt($s->plan_start)) {
                        $warn[] = $o->partLabel().' '.$s->name.'（確定・'.$s->plan_start->format('n/j H:i').' 始まり）の前の '.$prev->name.' が '.$prev->plan_end->format('n/j H:i').' に終わる';
                    }
                    $prev = $s;
                }
            }
            if ($warn) {
                $run->update(['message' => mb_substr(trim(($note ? $note."\n" : '').'確定の工程に、前の工程が間に合っていません。確定を外すか、後ろへ動かしてください: '.implode(' ／ ', array_slice($warn, 0, 5)).(count($warn) > 5 ? ' ほか '.(count($warn) - 5).' 件' : '')), 0, 1000)]);
            }
            AuditLog::note('plan', '計画を組み直した（'.$run->engineLabel().'）: 動いた工程 '.$moved.' 件・遅れる受注 '.$late.' 件'.($reason ? '・理由 '.$reason : ''), $by, 'plan_run:'.$run->id);
            return $run;
        });
    }

    /** 確定にする・外す（確定の工程は組み直しで動かさない） */
    /**
     * 手直し: 工程を、人が決めた機械・時刻に置いて確定にし、まわりを組み直す（組み直しは、いつものエンジンの「なるべく動かさない」）。
     * 組めなかったら、元の位置に戻して理由を投げる。
     */
    public function move(OrderStep $s, int $machineId, Carbon $start, ?User $by = null): PlanRun
    {
        $cal = WorkCalendar::forMachine($machineId);          // 動かす先の機械の稼働
        $from = WorkCalendar::forMachine($s->resource_id);    // いまの機械の稼働
        if ($s->status !== 'todo') {
            throw new \DomainException('着手した工程・終わった工程は動かせません。');
        }
        if (! $s->plan_start || ! $s->plan_end || ! $s->resource_id) {
            throw new \DomainException('計画が無い工程は動かせません。先に計画を組んでください。');
        }
        if ($machineId !== $s->resource_id && ! in_array($machineId, $s->candidates(), true)) {
            throw new \DomainException('この工程は、その機械では作れません（受注の工程の「代わりに使える機械」に入っている機械へ動かせます）。');
        }
        $start = $cal->align($start->copy()->second(0));
        if ($start->lt($cal->align(now()->second(0)))) {
            throw new \DomainException('いまより前には動かせません。');
        }
        foreach ($s->order->steps as $p) {
            if ($p->lot_id === $s->lot_id && $p->seq < $s->seq && $p->locked && $p->plan_end && $p->plan_end->gt($start)) {
                throw new \DomainException('前の工程（'.$p->name.'）が '.$p->plan_end->format('n/j H:i').' まで確定になっています。それより後へ動かしてください。');
            }
        }
        $old = $s->only(['plan_start', 'plan_end', 'resource_id', 'locked']);
        $end = $cal->add($start, max(1, $from->between($s->plan_start, $s->plan_end)));   // かかる時間（稼働の分）はそのまま、動かす先の機械の稼働で数え直す
        $names = Machine::whereIn('id', [$s->resource_id, $machineId])->pluck('name', 'id');
        // 動かせないもの（機械を止める時間・確定や着手の工程）に重なる位置は、組み直す前に断る
        if (Machine::where('id', $machineId)->value('kind') !== 'outside') {
            if ($st = \App\Models\ResourceStop::where('resource_id', $machineId)->where('from_at', '<', $end)->where('to_at', '>', $start)->first()) {
                throw new \DomainException('その時間は、'.($names[$machineId] ?? '機械').'を止める時間（'.$st->from_at->format('n/j H:i').'〜'.$st->to_at->format('n/j H:i').'）に当たります。');
            }
            $hit = OrderStep::with('order')->where('resource_id', $machineId)->where('id', '!=', $s->id)->where('status', '!=', 'done')
                ->where(fn ($q) => $q->where('locked', true)->orWhere('status', 'started'))->where('plan_start', '<', $end)->where('plan_end', '>', $start)->first();
            if ($hit) {
                throw new \DomainException('その時間は、'.($names[$machineId] ?? '機械').'に動かせない工程（'.$hit->order->no.' '.$hit->name.'・'.$hit->plan_start->format('n/j H:i').'〜'.$hit->plan_end->format('n/j H:i').'）があります。');
            }
        }
        // 同じ受注（ロット）の前の工程が、いちばん早く進んでも終わらない時刻には置けない
        $s->order->loadMissing(['steps', 'lots', 'packages']);
        $t = now()->second(0);
        $last = null;
        foreach ($s->order->parts() as $part) {
            if (! $part->steps->contains('id', $s->id)) {
                continue;
            }
            foreach ($part->steps as $p) {
                if ($p->id === $s->id) {
                    break;
                }
                if ($p->status === 'done') {
                    continue;
                }
                $t = $p->status === 'started' ? ($p->plan_end && $p->plan_end->gt($t) ? $p->plan_end->copy() : $t)
                    : ($p->locked && $p->plan_end ? ($p->plan_end->gt($t) ? $p->plan_end->copy() : $t) : WorkCalendar::forMachine($p->resource_id)->add($t, $p->minutes()));
                $last = $p;
            }
        }
        if ($last && $t->gt($start)) {
            throw new \DomainException('その時刻には置けません。前の工程（'.$last->name.'）が、いちばん早くても '.$t->format('n/j H:i').' に終わります。');
        }
        $s->update(['plan_start' => $start, 'plan_end' => $end, 'resource_id' => $machineId, 'locked' => true]);
        $what = $s->order->no.' '.$s->name.' を '.($machineId !== $old['resource_id'] ? ($names[$old['resource_id']] ?? '').' → '.($names[$machineId] ?? '').' ' : '').$start->format('n/j H:i').' へ';
        $run = $this->replan('手で動かした: '.$what, $by, null, 'keep');
        if ($run->status !== 'done') {
            $s->update($old);
            throw new \DomainException('この位置では組めませんでした（元に戻しました）: '.$run->message);
        }
        // 動かした工程そのものも、動いた工程の記録に残す
        if (! PlanChange::where('plan_run_id', $run->id)->where('order_step_id', $s->id)->exists()) {
            PlanChange::create(['plan_run_id' => $run->id, 'order_step_id' => $s->id, 'before_start' => $old['plan_start'], 'before_end' => $old['plan_end'], 'after_start' => $start, 'after_end' => $end,
                'before_resource_id' => $machineId !== $old['resource_id'] ? $old['resource_id'] : null, 'after_resource_id' => $machineId !== $old['resource_id'] ? $machineId : null]);
            $run->update(['steps_moved' => $run->steps_moved + 1]);
        }
        AuditLog::note('plan', '手で動かした: '.$what, $by, 'step:'.$s->id);
        return $run;
    }

    public function lock(OrderStep $s, bool $locked, ?User $by = null): void
    {
        if ($locked && ! $s->plan_start) {
            throw new \DomainException('計画が無い工程は確定にできません。先に計画を組んでください。');
        }
        $s->update(['locked' => $locked]);
        AuditLog::note('plan', ($locked ? '確定にした: ' : '確定を外した: ').$s->order->no.' '.$s->name, $by, 'step:'.$s->id);
    }
}
