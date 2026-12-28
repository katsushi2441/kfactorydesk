<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\FreppleEngine;
use App\Services\Planner;
use Illuminate\Console\Command;

/** 計画を組み直す（画面の「組み直す」と同じ）。--show で、機械ごとの計画を並べて出す */
class Replan extends Command
{
    protected $signature = 'kfactorydesk:replan {--reason=コマンドから} {--engine= : このときだけ使うエンジン（frepple_ortools・builtin・ortools・frepple。無ければ設定のもの）} {--mode= : OR-Tools のときの組み直し方（keep=なるべく動かさない pack=段取りを減らして並べ直す）} {--show : 組み直したあとの計画を出す} {--ping : 設定してある frePPLe と OR-Tools につながるかだけ確かめる}';

    protected $description = '計画を組み直し、動いた工程の数を出す';

    public function handle(Planner $planner): int
    {
        if ($this->option('ping')) {
            $n = 0;
            foreach (['frepple' => FreppleEngine::class, 'ortools' => \App\Services\OrtoolsEngine::class] as $key => $class) {
                if (! config("kfactorydesk.$key.url")) {
                    continue;
                }
                $n++;
                try {
                    $this->info(app($class)->ping());
                } catch (\Throwable $e) {
                    $this->error($e->getMessage());
                    return self::FAILURE;
                }
            }
            if (! $n) {
                $this->line('frePPLe も OR-Tools も設定がありません（内蔵のエンジンで動きます）。');
            }
            return self::SUCCESS;
        }
        $run = $planner->replan((string) $this->option('reason'), null, null, $this->option('mode'), $this->option('engine'));
        if ($run->status !== 'done') {
            $this->error('組み直せませんでした（'.$run->engineLabel().'）: '.$run->message);
            return self::FAILURE;
        }
        $this->info("組み直しました（{$run->engineLabel()}）: 工程 {$run->steps_total} 件のうち動いた {$run->steps_moved} 件・遅れる受注 {$run->orders_late} 件");
        if ($this->option('show')) {
            $rows = [];
            foreach (Order::with(['steps.resource'])->whereIn('status', ['open', 'making'])->orderBy('no')->get() as $o) {
                foreach ($o->steps as $s) {
                    $rows[] = [$s->resource?->code, $o->no, $s->name, $s->statusLabel().($s->locked ? '・確定' : ''), $s->plan_start?->format('m/d H:i'), $s->plan_end?->format('m/d H:i'), $s->part()->deadline()->format('m/d H:i'), $o->isLate() ? '遅れ' : ''];
                }
            }
            usort($rows, fn ($a, $b) => [$a[0], $a[4]] <=> [$b[0], $b[4]]);
            $this->table(['機械', '受注', '工程', '状態', '開始', '終了', '期限', ''], $rows);
        }
        return self::SUCCESS;
    }
}
