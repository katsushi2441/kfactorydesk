<?php

namespace App\Console\Commands;

use App\Models\Machine;
use App\Models\Order;
use App\Models\SideResource;
use App\Services\WorkCalendar;
use Illuminate\Console\Command;

/** いまの計画が決まりを守っているかを点検する（機械の重なり・人と金型の数・工程の順番・休みの日）。守れていない所を並べる */
class CheckPlan extends Command
{
    protected $signature = 'kfactorydesk:check-plan {--engine= : 先にこのエンジンで組み直してから点検する}';

    protected $description = '計画が決まりを守っているかを点検する';

    public function handle(): int
    {
        if ($e = $this->option('engine')) {
            $run = app(\App\Services\Planner::class)->replan('点検の前に組み直した', null, null, null, $e);
            $this->line('組み直し（'.$run->engineLabel().'）: '.$run->status.' '.$run->message);
        }
        $cal = new WorkCalendar();
        $orders = Order::with(['steps.lot', 'lots', 'packages'])->whereIn('status', ['open', 'making'])->get();
        $bad = [];
        $byMachine = $bySide = [];
        $outside = Machine::where('kind', 'outside')->pluck('id')->flip();
        foreach (Order::chains($orders) as $o) {
            $prev = null;
            foreach ($o->steps as $s) {
                if ($s->status === 'done') {
                    continue;
                }
                if (! $s->plan_start || ! $s->plan_end) {
                    $bad[] = "計画が無い: {$o->partLabel()} {$s->name}";
                    continue;
                }
                if ($s->status === 'todo') {
                    if ($prev && $s->plan_start->lt($prev->plan_end)) {
                        $bad[] = "順番が逆: {$o->partLabel()} {$prev->name} の終わり {$prev->plan_end} より前に {$s->name} が始まる {$s->plan_start}";
                    }
                    if (! WorkCalendar::forMachine($s->resource_id)->isWorking($s->plan_start)) {
                        $bad[] = "機械の稼働の外に始まる: {$o->partLabel()} {$s->name} {$s->plan_start}";
                    }
                    $need = $s->minutes() - (int) $s->setup_minutes + (int) ($s->setup_minutes_same ?? $s->setup_minutes);   // 段取りが一番短いとき
                    if (WorkCalendar::forMachine($s->resource_id)->between($s->plan_start, $s->plan_end) < min($need, $s->minutes()) - 1) {
                        $bad[] = "稼働の時間が足りない: {$o->partLabel()} {$s->name} {$s->plan_start}〜{$s->plan_end}（要る ".min($need, $s->minutes()).' 分）';
                    }
                }
                $iv = [$s->plan_start->getTimestamp(), $s->plan_end->getTimestamp(), $o->partLabel().' '.$s->name, $s->status === 'todo'];
                if ($s->resource_id && ! $outside->has($s->resource_id)) {
                    $byMachine[$s->resource_id][] = $iv;
                }
                foreach ($s->sideIds() as $sid) {
                    $bySide[$sid][] = $iv;
                }
                $prev = $s;
            }
        }
        $over = function (array $ivs, int $cap): ?string {
            foreach ($ivs as $a) {   // どれかの工程の始まりの時点で、重なっている数を数える
                $hit = array_filter($ivs, fn ($b) => $b[0] <= $a[0] && $b[1] > $a[0]);
                if (count($hit) > $cap && in_array(true, array_column($hit, 3), true)) {   // 着手した工程どうしの重なりは実績なので、計画の誤りに数えない
                    return implode(' ／ ', array_column($hit, 2)).'（'.date('n/j H:i', $a[0]).'）';
                }
            }
            return null;
        };
        $names = Machine::pluck('name', 'id');
        foreach ($byMachine as $id => $ivs) {
            if ($x = $over($ivs, 1)) {
                $bad[] = "機械が重なる: {$names[$id]}: $x";
            }
        }
        foreach (SideResource::where('active', true)->get() as $t) {
            if ($x = $over($bySide[$t->id] ?? [], max(1, (int) $t->capacity))) {
                $bad[] = "人・金型が足りない: {$t->name}（同時に {$t->capacity}）: $x";
            }
        }
        foreach ($bad as $b) {
            $this->error($b);
        }
        $this->info('点検: 守れていない所 '.count($bad).' 件（機械 '.count($byMachine).' 台・人と金型 '.count($bySide).' 件・ロットに分けた受注 '.$orders->filter(fn ($o) => $o->lots->isNotEmpty())->count().' 件）');
        return $bad ? self::FAILURE : self::SUCCESS;
    }
}
