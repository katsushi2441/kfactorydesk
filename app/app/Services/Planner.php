<?php

namespace App\Services;

use App\Models\AuditLog;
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
        return in_array($e, ['frepple', 'ortools'], true) ? $e : 'builtin';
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
            foreach (['ortools' => OrtoolsEngine::class, 'frepple' => FreppleEngine::class] as $k => $cls) {
                if ((string) config("kfactorydesk.{$k}.url") === '') {
                    continue;
                }
                try {
                    app($cls)->ping();
                    $out[$k] = PlanRun::ENGINES[$k];
                } catch (\Throwable) {
                    // つながらないエンジンは選ばせない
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
            $e = in_array($engine, ['builtin', 'frepple', 'ortools'], true) ? $engine : $this->engineName();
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
        $engine = in_array($engine, ['builtin', 'frepple', 'ortools'], true) ? $engine : $this->engineName();
        $orders = Order::with(['steps.resource', 'steps.order', 'materials'])->whereIn('status', ['open', 'making'])->get();
        $before = [];
        foreach ($orders as $o) {
            foreach ($o->steps as $s) {
                $before[$s->id] = [$s->plan_start?->copy(), $s->plan_end?->copy()];
            }
        }
        $mode = $engine === 'ortools' ? ($mode === 'pack' ? 'pack' : 'keep') : null;
        $note = null;
        try {
            $eng = match ($engine) { 'frepple' => app(FreppleEngine::class), 'ortools' => app(OrtoolsEngine::class), default => app(BuiltinEngine::class) };
            if ($engine === 'ortools') {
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
                    [$bs, $be] = $before[$s->id];
                    if (($bs?->getTimestamp() !== $ns->getTimestamp()) || ($be?->getTimestamp() !== $ne->getTimestamp())) {
                        $s->update(['plan_start' => $ns, 'plan_end' => $ne]);
                        PlanChange::create(['plan_run_id' => $run->id, 'order_step_id' => $s->id, 'before_start' => $bs, 'before_end' => $be, 'after_start' => $ns, 'after_end' => $ne]);
                        $moved++;
                    }
                }
            }
            foreach ($purchases as [$mid, $qty, $orderAt, $arriveAt, $peg]) {
                MaterialPlan::create(['plan_run_id' => $run->id, 'material_id' => $mid, 'quantity' => $qty, 'order_at' => $orderAt, 'arrive_at' => $arriveAt, 'orders' => $peg]);
            }
            $late = Order::with('steps')->whereIn('status', ['open', 'making'])->get()->filter(fn (Order $o) => $o->isLate())->count();
            $run->update(['steps_total' => $total, 'steps_moved' => $moved, 'orders_late' => $late]);
            AuditLog::note('plan', '計画を組み直した（'.$run->engineLabel().'）: 動いた工程 '.$moved.' 件・遅れる受注 '.$late.' 件'.($reason ? '・理由 '.$reason : ''), $by, 'plan_run:'.$run->id);
            return $run;
        });
    }

    /** 確定にする・外す（確定の工程は組み直しで動かさない） */
    public function lock(OrderStep $s, bool $locked, ?User $by = null): void
    {
        if ($locked && ! $s->plan_start) {
            throw new \DomainException('計画が無い工程は確定にできません。先に計画を組んでください。');
        }
        $s->update(['locked' => $locked]);
        AuditLog::note('plan', ($locked ? '確定にした: ' : '確定を外した: ').$s->order->no.' '.$s->name, $by, 'step:'.$s->id);
    }
}
