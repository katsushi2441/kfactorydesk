<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\ResourceStop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * frePPLe（Community Edition・MIT）を計画のエンジンとして使う。REST API でつなぐだけで、frePPLe のコードは入れない。
 *  1. frePPLe の中身を空にして、いまの受注・工程・機械・稼働の時間を送る（frePPLe はこのシステム専用に1つ動かす）
 *  2. 計画を走らせる（有限能力）
 *  3. 工程ごとの計画（workorder）を読んで、開始・終了を返す
 * frePPLe は納期から逆算して、間に合う一番遅い時刻に置く（内蔵のエンジンは前詰め）。
 * 着手・確定の工程は frePPLe に送らず、その時間は機械の稼働を止めて表す。残りの工程は、その終わりより前には置かせない（fence）。
 * 名前のつなぎ: 受注=demand／受注の工程の並び=routing（名前は受注番号）／工程=operation（名前は 受注番号/工程の番号）／機械=resource。
 */
class FreppleEngine
{
    private const LOC = 'factory';
    private const CAL = 'worktime';

    private string $url;

    public function __construct()
    {
        $this->url = (string) config('kfactorydesk.frepple.url');
    }

    /** @return array<int, array{0: Carbon, 1: Carbon}> */
    public function plan(Collection $orders, Carbon $now): array
    {
        if ($this->url === '') {
            throw new RuntimeException('frePPLe の場所（KFACTORYDESK_FREPPLE_URL）が決まっていません。');
        }
        $cal = new WorkCalendar();
        $this->task('/execute/api/empty/?all=1');
        $this->param('currentdate', $now->format('Y-m-d H:i:s'));

        // 稼働の時間
        $this->put('calendar', [['name' => self::CAL, 'defaultvalue' => 0]]);
        $days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        $week = [];
        foreach ($days as $i => $d) {
            $week[$d] = in_array($i, $cal->days(), true);
        }
        $hm = fn (int $m) => sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
        $bucket = fn (string $c) => ['calendar' => $c, 'value' => 1, 'priority' => 10, 'starttime' => $hm($cal->startMin()), 'endtime' => $hm($cal->endMin() - 1).''] + $week;
        $this->post('calendarbucket', $bucket(self::CAL));
        $this->put('location', [['name' => self::LOC, 'available' => self::CAL]]);
        $this->put('customer', [['name' => 'customer']]);

        // 機械。止める時間と、動かさない工程がふさぐ時間は、機械ごとの稼働から抜く
        $blocked = [];
        foreach (ResourceStop::where('to_at', '>', $now)->get() as $st) {
            $blocked[$st->resource_id][] = [$st->from_at, $st->to_at];
        }
        $send = [];      // 受注 => 送る工程
        $fence = [];     // 受注 => 残りの工程を始めてよい時刻
        foreach ($orders as $o) {
            $ready = $now->copy();
            foreach ($o->steps as $s) {
                if ($s->status === 'done') {
                    $ready = $this->later($ready, $s->actual_end ?? $s->plan_end);
                } elseif ($s->isFixed()) {
                    $from = $s->actual_start ?? $s->plan_start ?? $now;
                    $to = $s->status === 'started' ? $this->later($now, $s->plan_end ?? $cal->add($from, $s->minutes())) : ($s->plan_end ?? $from);
                    if ($s->resource_id && $to->gt($from)) {
                        $blocked[$s->resource_id][] = [$from, $to];
                    }
                    $ready = $this->later($ready, $to);
                } else {
                    $send[$o->id][] = $s;
                }
            }
            $fence[$o->id] = $ready;
        }
        $res = Machine::where('active', true)->get();
        foreach ($res as $r) {
            $row = ['name' => $this->resName($r), 'location' => self::LOC, 'maximum' => 1];
            if ($r->kind === 'outside') {
                $row['constrained'] = false;   // 外注先は能力を数えない
            } elseif (! empty($blocked[$r->id])) {
                $c = 'worktime-'.$r->id;
                $this->put('calendar', [['name' => $c, 'defaultvalue' => 0]]);
                $this->post('calendarbucket', $bucket($c));
                foreach ($blocked[$r->id] as [$f, $t]) {
                    $this->post('calendarbucket', ['calendar' => $c, 'value' => 0, 'priority' => 1, 'startdate' => $f->format('Y-m-d\TH:i:s'), 'enddate' => $t->format('Y-m-d\TH:i:s')]);
                }
                $row['available'] = $c;
            }
            $this->put('resource', [$row]);
        }
        $resById = $res->keyBy('id');

        // 受注ごとに、品目・工程の並び・工程・機械の割り当て・受注を送る
        $items = $routings = $ops = $opres = $demands = [];
        foreach ($orders as $o) {
            if (empty($send[$o->id])) {
                continue;
            }
            $items[] = ['name' => $o->no, 'description' => mb_substr($o->item_name, 0, 200)];
            $routings[] = ['name' => $o->no, 'type' => 'routing', 'item' => $o->no, 'location' => self::LOC];
            foreach (array_values($send[$o->id]) as $i => $s) {
                $name = $o->no.'/'.$s->seq;
                $op = ['name' => $name, 'type' => 'time_per', 'location' => self::LOC, 'owner' => $o->no, 'priority' => $s->seq,
                    'duration' => $this->dur($s->setup_minutes * 60), 'duration_per' => $this->dur((float) $s->seconds_per_unit)];
                if ($i === 0 && $fence[$o->id]->gt($now)) {
                    $op['fence'] = $this->dur($fence[$o->id]->getTimestamp() - $now->getTimestamp());
                }
                $ops[] = $op;
                if ($s->resource_id && isset($resById[$s->resource_id])) {
                    $opres[] = ['operation' => $name, 'resource' => $this->resName($resById[$s->resource_id]), 'quantity' => 1];
                }
            }
            $demands[] = ['name' => $o->no, 'item' => $o->no, 'location' => self::LOC, 'customer' => 'customer', 'quantity' => $o->quantity,
                'due' => $o->deadline()->format('Y-m-d\TH:i:s'), 'priority' => $o->priority, 'status' => 'open'];
        }
        if (! $demands) {
            return [];
        }
        $this->put('item', $items);
        $this->put('operation', $routings);   // 工程の並び（親）を先に入れないと、工程（子）が入らない
        $this->put('operation', $ops);
        foreach ($opres as $r) {
            $this->post('operationresource', $r);   // まとめて送ると重複と誤って判定される（frePPLe 10.0 で実測）ので1件ずつ
        }
        $this->put('demand', $demands);

        $this->task('/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply');

        $bySeq = [];
        foreach ($orders as $o) {
            foreach ($send[$o->id] ?? [] as $s) {
                $bySeq[$o->no.'/'.$s->seq] = $s->id;
            }
        }
        $out = [];
        foreach ($this->get('/api/input/workorder/?format=json') as $w) {
            $id = $bySeq[$w['operation'] ?? ''] ?? null;
            if ($id && ! empty($w['startdate']) && ! empty($w['enddate'])) {
                $out[$id] = [Carbon::parse($w['startdate'], $now->getTimezone()), Carbon::parse($w['enddate'], $now->getTimezone())];
            }
        }
        if (! $out) {
            throw new RuntimeException('frePPLe から計画が返ってきませんでした。');
        }
        return $out;
    }

    /** つながるかを確かめる（設定の画面・コマンドから） */
    public function ping(): string
    {
        $r = $this->http()->get($this->url.'/api/common/parameter/?format=json');
        if (! $r->successful()) {
            throw new RuntimeException('frePPLe につながりません（HTTP '.$r->status().'）。');
        }
        return 'frePPLe につながりました。';
    }

    private function resName(Machine $r): string { return $r->code.' '.$r->name; }

    private function later(Carbon $a, ?Carbon $b): Carbon { return $b && $b->gt($a) ? $b->copy() : $a->copy(); }

    /** 秒を frePPLe の時間の書き方（HH:MM:SS.mmm）に */
    private function dur(float $sec): string
    {
        $whole = (int) floor($sec);
        return sprintf('%02d:%02d:%06.3f', intdiv($whole, 3600), intdiv($whole % 3600, 60), $sec - $whole + $whole % 60);
    }

    private function http()
    {
        return Http::withBasicAuth((string) config('kfactorydesk.frepple.user'), (string) config('kfactorydesk.frepple.password'))
            ->acceptJson()->asJson()->timeout(120);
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
    private function task(string $path): void
    {
        $r = $this->http()->post($this->url.$path);
        $id = $r->json('taskid');
        if (! $r->successful() || ! $id) {
            throw new RuntimeException("frePPLe のタスクを始められませんでした（{$path}）: ".mb_substr($r->body(), 0, 300));
        }
        for ($i = 0; $i < 150; $i++) {
            usleep(800000);
            $s = $this->http()->get($this->url.'/execute/api/status/?id='.$id)->json((string) $id) ?? [];
            $st = (string) ($s['status'] ?? '');
            if ($st === 'Done') {
                return;
            }
            if ($st === 'Failed' || $st === 'Canceled') {
                throw new RuntimeException('frePPLe のタスクが失敗しました: '.mb_substr((string) ($s['message'] ?? ''), 0, 300));
            }
        }
        throw new RuntimeException('frePPLe のタスクが2分たっても終わりません。');
    }
}
