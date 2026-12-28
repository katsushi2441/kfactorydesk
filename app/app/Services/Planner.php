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
        return config('kfactorydesk.engine') === 'frepple' ? 'frepple' : 'builtin';
    }

    public function replan(?string $reason = null, ?User $by = null, ?Carbon $now = null): PlanRun
    {
        $now = ($now ?? now())->copy()->second(0);
        $engine = $this->engineName();
        $orders = Order::with(['steps.resource', 'steps.order', 'materials'])->whereIn('status', ['open', 'making'])->get();
        $before = [];
        foreach ($orders as $o) {
            foreach ($o->steps as $s) {
                $before[$s->id] = [$s->plan_start?->copy(), $s->plan_end?->copy()];
            }
        }
        try {
            $eng = $engine === 'frepple' ? app(FreppleEngine::class) : app(BuiltinEngine::class);
            $plan = $eng->plan($orders, $now);
            $purchases = $eng->purchases ?? [];
        } catch (\Throwable $e) {
            return PlanRun::create(['at' => now(), 'user_id' => $by?->id, 'user_name' => $by?->name, 'engine' => $engine, 'reason' => $reason,
                'status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000)]);
        }

        return DB::transaction(function () use ($orders, $plan, $purchases, $before, $engine, $reason, $by) {
            $run = PlanRun::create(['at' => now(), 'user_id' => $by?->id, 'user_name' => $by?->name, 'engine' => $engine, 'reason' => $reason, 'status' => 'done']);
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
