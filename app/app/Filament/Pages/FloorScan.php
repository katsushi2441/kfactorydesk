<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Package;
use App\Models\PackageMove;
use App\Models\Rack;
use App\Services\Floor;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * 現場（スマホ・ハンディ端末・バーコードリーダーをつないだ PC）。バーコードを読んで、4つのことをする。
 *  - 調べる: 棚・現物・看板・受注番号を読むと、いまの状態が出る
 *  - 棚に入れる・移す: 棚番を読んでから、現物のラベルを続けて読む
 *  - 工程の実績: 看板を読んで、着手・完了を押す
 *  - 積み込み: 現物のラベルを読むと、積み込み済みになる（受注の箱が全部そろうと出荷済み）
 * リーダーは、キーボードとして番号を打って Enter を送るもの（Bluetooth・USB・一体型の端末）をそのまま使える。
 */
class FloorScan extends Page
{
    protected string $view = 'filament.pages.floor-scan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?string $navigationLabel = '現場（バーコード）';

    protected static ?string $title = '現場（バーコード）';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'floor';

    public string $mode = 'ask';   // ask=調べる move=棚に入れる・移す step=工程の実績 ship=積み込み

    public string $code = '';

    public ?int $rackId = null;    // 棚に入れるときの、いまの棚

    public ?int $stepId = null;    // 実績を入れる工程

    public ?int $wipId = null;     // 調べるで読んだ中間品（「使い切った」を押せる）

    public array $result = [];     // 直前に読んだものの表示

    public array $log = [];        // この画面で続けて読んだもの（新しい順）

    public function setMode(string $m): void
    {
        if (in_array($m, ['ask', 'move', 'step', 'ship'], true)) {
            $this->mode = $m;
            $this->result = [];
            $this->stepId = null;
            $this->wipId = null;
            $this->code = '';
        }
    }

    public function clearRack(): void { $this->rackId = null; }

    private function say(string $kind, string $title, array $lines = []): void
    {
        $this->result = ['kind' => $kind, 'title' => $title, 'lines' => $lines];
        array_unshift($this->log, ['at' => now()->format('H:i:s'), 'kind' => $kind, 'text' => $title]);
        $this->log = array_slice($this->log, 0, 12);
        $this->dispatch('floor-scanned', kind: $kind);
    }

    public function scan(): void
    {
        $raw = $this->code;
        $this->code = '';
        $this->wipId = null;
        $hit = Floor::identify($raw, $this->mode === 'step' ? 'step' : null);
        if ($hit['type'] === 'empty') {
            return;
        }
        $u = auth()->user();
        try {
            match ($this->mode) {
                'move' => $this->doMove($hit, $u),
                'step' => $this->doStep($hit),
                'ship' => $this->doShip($hit, $u),
                default => $this->doAsk($hit),
            };
        } catch (\DomainException $e) {
            $this->say('ng', $e->getMessage(), ['読んだ番号: '.$hit['code']]);
        }
    }

    private function unknown(array $hit, string $want): void
    {
        $this->say('ng', $hit['type'] === 'unknown' ? 'この番号は登録がありません' : $want, ['読んだ番号: '.$hit['code']]);
    }

    private function packageLines(Package $p): array
    {
        return [
            $p->order->no.' '.$p->order->item_name.'（'.($p->order->customer?->name ?? '—').'）',
            $p->kindLabel().'・箱 '.$p->box_no.($p->quantity ? '・'.number_format($p->quantity).' '.$p->order->unit : ''),
            '出荷予定 '.((($p->lot?->ship_date) ?? $p->order->ship_date)?->format('n/j') ?? '—').($p->lot ? '（'.$p->lot->label().'）' : '').'・'.($p->order->carrier ?? '便の指定なし'),
            $p->shipped_at ? ($p->kind === 'wip' ? '使い切った' : '積み込み済み').'（'.$p->shipped_at->format('n/j H:i').'）' : ($p->rack ? '棚 '.$p->rack->code.'（'.($p->rack->zone ?? '').'）' : 'まだ棚に入っていません'),
        ];
    }

    private function doAsk(array $hit): void
    {
        switch ($hit['type']) {
            case 'rack':
                $ps = $hit['rack']->packages()->with('order')->orderBy('label')->get();
                $this->say('ok', '棚 '.$hit['rack']->code.'（'.($hit['rack']->zone ?? '').'）: '.$ps->count().' 件', $ps->map(fn ($p) => $p->label.'　'.$p->order->item_name.'　出荷 '.((($p->lot?->ship_date) ?? $p->order->ship_date)?->format('n/j') ?? '—'))->all());
                break;
            case 'package':
                $this->say('ok', 'ラベル '.$hit['package']->label, $this->packageLines($hit['package']));
                $this->wipId = $hit['package']->kind === 'wip' && ! $hit['package']->shipped_at ? $hit['package']->id : null;
                break;
            case 'step':
                $s = $hit['step'];
                $this->say('ok', '看板 '.$s->order->no.' '.$s->name, [$s->order->item_name.'（'.($s->order->customer?->name ?? '—').'）・'.number_format($s->lot?->quantity ?? $s->order->quantity).' '.$s->order->unit.($s->lot ? '・出荷予定 '.(($s->lot->ship_date ?? $s->lot->due_date)->format('n/j')) : ''),
                    ($s->resource?->name ?? '機械なし').'・'.$s->statusLabel().($s->locked ? '・確定' : ''),
                    '計画 '.($s->plan_start ? $s->plan_start->format('n/j H:i').'〜'.$s->plan_end->format('n/j H:i') : 'まだ無い')]);
                break;
            case 'order':
                $o = $hit['order'];
                $lines = [$o->item_name.'（'.($o->customer?->name ?? '—').'）・'.number_format($o->quantity).' '.$o->unit, '出荷予定 '.($o->ship_date?->format('n/j') ?? '—').'・'.$o->statusLabel()];
                foreach ($o->lots as $l) {
                    $lines[] = $l->label().': '.number_format($l->quantity).' '.$o->unit.'・出荷予定 '.(($l->ship_date ?? $l->due_date)->format('n/j')).'・'.(Order::STATUSES[$l->status] ?? $l->status);
                }
                foreach ($o->steps as $s) {
                    $lines[] = '工程 '.$s->name.': '.$s->statusLabel().($s->plan_start && $s->status !== 'done' ? '（計画 '.$s->plan_start->format('n/j H:i').'〜）' : '');
                }
                foreach ($o->packages as $p) {
                    $lines[] = $p->kindLabel().' 箱'.$p->box_no.': '.($p->shipped_at ? ($p->kind === 'wip' ? '使い切った' : '積み込み済み') : ($p->rack ? '棚 '.$p->rack->code : '棚に無い'));
                }
                $this->say('ok', '受注 '.$o->no, $lines);
                break;
            default:
                $this->unknown($hit, '');
        }
    }

    private function doMove(array $hit, $u): void
    {
        if ($hit['type'] === 'rack') {
            $this->rackId = $hit['rack']->id;
            $this->say('ok', '棚 '.$hit['rack']->code.' を選びました。現物のラベルを読んでください', []);
            return;
        }
        if ($hit['type'] !== 'package') {
            $this->unknown($hit, '棚番か、現物のラベルを読んでください');
            return;
        }
        if (! $this->rackId || ! ($rack = Rack::find($this->rackId))) {
            $this->say('ng', '先に棚番を読んでください', ['読んだ番号: '.$hit['code']]);
            return;
        }
        $m = $hit['package']->moveTo($rack, $u);
        AuditLog::note('move', ($m->type === 'store' ? '棚に入れた: ' : '棚を移した: ').$hit['package']->label.' → '.$rack->code, $u, 'package:'.$hit['package']->id);
        $this->say('ok', $hit['package']->label.' を棚 '.$rack->code.' に'.($m->type === 'store' ? '入れました' : '移しました'), $this->packageLines($hit['package']->fresh(['order.customer', 'rack'])));
    }

    private function doStep(array $hit): void
    {
        if ($hit['type'] !== 'step') {
            $this->unknown($hit, '看板（受注番号＋工程の番号）を読んでください');
            return;
        }
        $s = $hit['step'];
        $this->stepId = $s->id;
        $this->say('ok', '看板 '.$s->order->no.' '.$s->name.'（'.$s->statusLabel().'）', [$s->order->item_name.'・'.number_format($s->lot?->quantity ?? $s->order->quantity).' '.$s->order->unit, ($s->resource?->name ?? '機械なし'),
            '計画 '.($s->plan_start ? $s->plan_start->format('n/j H:i').'〜'.$s->plan_end->format('n/j H:i') : 'まだ無い')]);
    }

    /** 調べるで読んだ中間品を、使い切り（次の工程に入れた）にする */
    public function useWip(): void
    {
        $p = $this->wipId ? Package::with(['order.customer', 'rack'])->find($this->wipId) : null;
        $this->wipId = null;
        if (! $p) {
            return;
        }
        try {
            $p->useUp(auth()->user());
            $this->say('ok', $p->label.' を使い切りにしました', [$p->order->no.' '.$p->order->item_name, '棚から外しました']);
        } catch (\DomainException $e) {
            $this->say('ng', $e->getMessage(), ['読んだ番号: '.$p->label]);
        }
    }

    public function stepAct(string $act): void
    {
        $s = $this->stepId ? \App\Models\OrderStep::with(['order', 'resource'])->find($this->stepId) : null;
        if (! $s) {
            return;
        }
        try {
            $act === 'start' ? $s->start(auth()->user()) : $s->finish(auth()->user());
            $o = $s->order->fresh();
            $this->say('ok', $s->order->no.' '.$s->name.' を'.($act === 'start' ? '着手にしました' : '完了にしました'), $o->status === 'made' ? ['この受注は全部の工程が終わりました。製品のラベル '.$o->boxes.' 箱ぶんを印刷して、棚に入れてください。']
                : (($lot = $s->lot?->fresh()) && $lot->status === 'made' ? ['ロット '.$lot->lot_no.' ができました。製品のラベル '.$lot->boxes.' 箱ぶんを印刷して、棚に入れてください。'] : []));
        } catch (\DomainException $e) {
            $this->say('ng', $e->getMessage(), []);
        }
    }

    private function doShip(array $hit, $u): void
    {
        if ($hit['type'] !== 'package') {
            $this->unknown($hit, '現物のラベルを読んでください');
            return;
        }
        $p = $hit['package'];
        if ($p->kind !== 'product') {
            $this->say('ng', '中間品は積み込めません', ['読んだ番号: '.$hit['code']]);
            return;
        }
        $p->ship($u);
        $o = $p->order->fresh(['packages']);
        $left = $o->packages->where('kind', 'product')->whereNull('shipped_at')->count();
        $this->say('ok', $p->label.' を積み込みました', [$o->no.' '.$o->item_name, $left === 0 ? 'この受注は全部積みました（出荷済み）' : 'あと '.$left.' 箱']);
    }

    protected function getViewData(): array
    {
        return ['rack' => $this->rackId ? Rack::find($this->rackId) : null, 'step' => $this->stepId ? \App\Models\OrderStep::with(['order', 'resource'])->find($this->stepId) : null,
            'moves' => PackageMove::with(['package', 'toRack', 'fromRack'])->where('user_id', auth()->id())->where('at', '>=', now()->startOfDay())->orderByDesc('id')->limit(8)->get()];
    }
}
