<?php

namespace App\Filament\Pages;

use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderStep;
use App\Models\PlanRun;
use App\Models\ResourceStop;
use App\Services\Planner;
use App\Services\WorkCalendar;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * 計画ボード。機械ごとに、工程がいつからいつまで入っているかを帯で見せる（稼働の時間だけを横に並べる）。
 * 「組み直す」を押すと計画を作り直し、動いた工程を前と後の時刻で一覧にする。
 * 着手・完了・確定の工程は動かさない。確定は、帯を選んで付け外しする。
 */
class PlanBoard extends Page
{
    protected string $view = 'filament.pages.plan-board';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = '計画ボード';

    protected static ?string $title = '計画ボード';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'plan-board';

    #[Url]
    public ?string $from = null;   // 表示のはじめの日

    #[Url]
    public ?string $order = null;  // 目立たせる受注番号

    #[Url]
    public ?int $run = null;       // 動いた工程を見せる組み直し

    public ?int $picked = null;    // 選んだ工程

    public int $days = 6;

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->from)) {
            $this->from = now()->toDateString();
        }
        $this->run ??= PlanRun::where('status', 'done')->max('id');
    }

    public function shift(int $n): void
    {
        $this->from = Carbon::parse($this->from)->addDays($n)->toDateString();
    }

    public function today(): void { $this->from = now()->toDateString(); }

    public function pick(int $id): void
    {
        $this->picked = $this->picked === $id ? null : $id;
        $s = $this->picked ? OrderStep::find($id) : null;
        $this->moveAt = $s?->plan_start?->format('Y-m-d\TH:i') ?? '';
        $this->moveMachine = $s?->resource_id;
    }

    public string $moveAt = '';      // 手直しの欄: 動かす先の時刻
    public ?int $moveMachine = null; // 手直しの欄: 動かす先の機械

    /**
     * ガントの横軸: 稼働日だけを横に並べ、1日は「どれかの機械が動いている時間」の端から端まで。
     * 稼働の型が機械ごとに違うときは、一番早い始まりから一番遅い終わりまでを取る（動いていない時間は、行ごとに灰色にする）。
     *
     * @return array{0: Carbon[], 1: int, 2: int, 3: array<int, WorkCalendar>} [日の一覧, 始まり（分）, 終わり（分）, 機械の id => 稼働]
     */
    private function axis(): array
    {
        $cals = [0 => new WorkCalendar()];
        foreach (Machine::where('active', true)->get() as $m) {
            $cals[$m->id] = $m->work_pattern_id ? WorkCalendar::forMachine($m->id) : $cals[0];
        }
        $start = min(array_map(fn ($c) => $c->startMin(), $cals));
        $end = max(array_map(fn ($c) => $c->endMin(), $cals));
        $out = [];
        $d = Carbon::parse($this->from)->startOfDay();
        for ($i = 0; $i < 60 && count($out) < $this->days; $i++, $d = $d->copy()->addDay()) {
            foreach ($cals as $c) {
                if ($c->isWorkday($d)) {
                    $out[] = $d->copy();
                    break;
                }
            }
        }
        return [$out, $start, $end, $cals];
    }

    /** ガントの帯を、つかんで落とした（$pct は、落とした行の左端からの位置 0〜100） */
    public function moveStep(int $id, int $machineId, float $pct): void
    {
        [$days, $from, $to] = $this->axis();
        if (! $days) {
            return;
        }
        $span = $to - $from;
        $x = max(0, min(99.999, $pct)) / 100 * count($days);
        $i = (int) floor($x);
        $min = (int) (round(($x - $i) * $span / 10) * 10);   // 10分きざみ
        $this->applyMove($id, $machineId, $days[$i]->copy()->addMinutes($from + min($min, $span - 10)));
    }

    /** 手直しの欄から動かす */
    public function moveTo(): void
    {
        if (! $this->picked || $this->moveAt === '') {
            Notification::make()->title('動かす先の時刻を入れてください。')->danger()->send();
            return;
        }
        $s = OrderStep::find($this->picked);
        $this->applyMove($this->picked, $this->moveMachine ?: (int) $s?->resource_id, Carbon::parse($this->moveAt));
    }

    private function applyMove(int $id, int $machineId, Carbon $at): void
    {
        if (! $this->guard() || ! ($s = OrderStep::with('order.steps')->find($id))) {
            return;
        }
        try {
            $run = app(Planner::class)->move($s, $machineId, $at, auth()->user());
            $this->run = $run->id;
            $this->picked = $id;
            $s->refresh();
            Notification::make()->title($s->order->no.' '.$s->name.' を '.$s->plan_start->format('n/j H:i').' に置いて確定にしました')
                ->body('まわりを組み直しました（'.$run->engineLabel().'）。動いた工程 '.$run->steps_moved.' 件・遅れる受注 '.$run->orders_late.' 件。')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('動かせませんでした')->body($e->getMessage())->danger()->persistent()->send();
        }
    }

    private function guard(): bool
    {
        if (! auth()->user()?->canPlan()) {
            Notification::make()->title('計画を直せるのは、責任者と管理者です。')->danger()->send();
            return false;
        }
        return true;
    }

    public function toggleLock(): void
    {
        if (! $this->guard() || ! ($s = OrderStep::with('order')->find($this->picked))) {
            return;
        }
        try {
            app(Planner::class)->lock($s, ! $s->locked, auth()->user());
            Notification::make()->title($s->fresh()->locked ? '確定にしました（組み直しで動きません）' : '確定を外しました')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('できませんでした')->body($e->getMessage())->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('replan')->label('組み直す')->icon('heroicon-o-arrow-path')->color('primary')
                ->visible(fn () => (bool) auth()->user()?->canPlan())
                ->modalHeading('計画を組み直しますか')
                ->modalDescription('着手・完了・確定の工程は動かしません。動いた工程は、前と後の時刻で下に並びます。')
                ->schema([
                    Select::make('engine')->label('計画のエンジン')->options(fn () => app(Planner::class)->engines())->selectablePlaceholder(false)->live()
                        ->default(fn () => array_key_exists(app(Planner::class)->engineName(), app(Planner::class)->engines()) ? app(Planner::class)->engineName() : 'builtin')
                        ->visible(fn () => count(app(Planner::class)->engines()) > 1)
                        ->helperText('frePPLe＋OR-Tools＝材料がそろう日を frePPLe が出し、機械の順番を OR-Tools が決める（主のエンジン）。内蔵＝前から詰める（一瞬・材料は見ない）。OR-Tools＝材料を見ない。frePPLe＝期限から逆算して置く。'),
                    Select::make('mode')->label('組み直し方')->options(\App\Models\PlanRun::MODES)->default('keep')->selectablePlaceholder(false)
                        ->visible(fn ($get) => in_array($get('engine') ?: app(Planner::class)->engineName(), ['ortools', 'frepple_ortools'], true))
                        ->helperText('「なるべく動かさない」は、当たる所だけを動かします。「段取りを減らして並べ直す」は、同じ段取りの組を続けるように全体を並べ直します。どちらも、期限に遅れないことを先にします。'),
                    TextInput::make('reason')->label('理由（記録に残ります）')->placeholder('例: 納期の変更・飛び込みの受注・機械の故障')->maxLength(200),
                ])
                ->action(function (array $data) {
                    $r = app(Planner::class)->replan(($data['reason'] ?? '') ?: null, auth()->user(), null, $data['mode'] ?? null, $data['engine'] ?? null);
                    $this->run = $r->status === 'done' ? $r->id : $this->run;
                    $this->picked = null;
                    $r->status === 'done'
                        ? Notification::make()->title("組み直しました（{$r->engineLabel()}）")->body("動いた工程 {$r->steps_moved} 件・遅れる受注 {$r->orders_late} 件")->success()->send()
                        : Notification::make()->title('組み直せませんでした')->body(new HtmlString(nl2br(e((string) $r->message))))->danger()->persistent()->send();
                }),
            Action::make('stop')->label('機械を止める')->icon('heroicon-o-wrench-screwdriver')->color('gray')
                ->visible(fn () => (bool) auth()->user()?->canPlan())
                ->modalDescription('故障・点検で機械を使えない時間を入れます。入れたあと「組み直す」を押すと、その時間を避けて並べ直します。')
                ->schema([
                    Select::make('resource_id')->label('機械')->options(fn () => Machine::where('active', true)->where('kind', 'machine')->orderBy('sort')->get()->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name]))->required(),
                    DateTimePicker::make('from_at')->label('いつから')->seconds(false)->default(fn () => now()->second(0))->required(),
                    DateTimePicker::make('to_at')->label('いつまで')->seconds(false)->after('from_at')->required(),
                    TextInput::make('reason')->label('理由')->maxLength(100),
                ])
                ->action(function (array $data) {
                    $st = ResourceStop::create($data);
                    \App\Models\AuditLog::note('plan', '機械を止める時間を入れた: '.$st->resource->name.' '.$st->from_at->format('n/j H:i').'〜'.$st->to_at->format('n/j H:i').($st->reason ? '（'.$st->reason.'）' : ''), null, 'stop:'.$st->id);
                    Notification::make()->title('入れました。「組み直す」を押すと、この時間を避けて並べ直します。')->success()->send();
                }),
        ];
    }

    public function removeStop(int $id): void
    {
        if ($this->guard() && ($st = ResourceStop::find($id))) {
            $st->delete();
            Notification::make()->title('止める時間を消しました。「組み直す」で計画に反映します。')->success()->send();
        }
    }

    protected function getViewData(): array
    {
        [$dayList, $axisStart, $axisEnd, $cals] = $this->axis();
        $span = $axisEnd - $axisStart;
        $index = [];
        foreach ($dayList as $i => $x) {
            $index[$x->toDateString()] = $i;
        }
        $total = max(1, count($dayList) * $span);
        // 時刻 → 横の位置（0〜100）。稼働の外は、直前の稼働の終わり（か次の始まり）に寄せる
        $pos = function (Carbon $t) use ($index, $axisStart, $span, $total, $dayList): float {
            $first = $dayList[0] ?? null;
            if (! $first || $t->lt($first)) {
                return 0.0;
            }
            $key = $t->toDateString();
            if (! isset($index[$key])) {
                $next = collect($dayList)->first(fn ($x) => $x->gt($t));
                return $next ? $index[$next->toDateString()] * $span / $total * 100 : 100.0;
            }
            $m = min($span, max(0, $t->hour * 60 + $t->minute - $axisStart));
            return ($index[$key] * $span + $m) / $total * 100;
        };
        $winStart = $dayList ? $dayList[0]->copy() : now();
        $winEnd = $dayList ? end($dayList)->copy()->endOfDay() : now();

        $machines = Machine::where('active', true)->orderBy('sort')->orderBy('id')->get();
        $steps = OrderStep::with(['order.customer', 'order.steps.lot', 'order.lots', 'order.packages', 'lot'])->whereNotNull('plan_start')->whereNotNull('resource_id')
            ->where('plan_end', '>=', $winStart)->where('plan_start', '<=', $winEnd)
            ->whereHas('order', fn ($q) => $q->where('status', '!=', 'cancelled'))->orderBy('plan_start')->get();
        $changed = $this->run ? \App\Models\PlanChange::where('plan_run_id', $this->run)->pluck('order_step_id')->flip() : collect();
        $rows = [];
        $lateOf = [];
        foreach ($machines as $m) {
            $bars = [];
            foreach ($steps->where('resource_id', $m->id) as $s) {
                $l = $pos($s->plan_start);
                $r = $pos($s->plan_end);
                if ($r - $l < 0.25) {
                    $r = min(100, $l + 0.25);
                }
                $late = $lateOf[$s->order_id.'/'.$s->lot_id] ??= $s->part()->isLate();
                $bars[] = ['drag' => $s->status === 'todo', 'id' => $s->id, 'left' => round($l, 3), 'width' => round($r - $l, 3), 'no' => $s->order->no, 'name' => $s->name, 'item' => $s->order->item_name,
                    'status' => $s->status, 'locked' => $s->locked, 'late' => $late, 'moved' => $changed->has($s->id), 'hl' => $this->order && $s->order->no === $this->order,
                    'tip' => $s->order->no.' '.$s->order->item_name.'｜'.$s->name.'｜'.$s->plan_start->format('n/j H:i').'〜'.$s->plan_end->format('n/j H:i').'｜'.$s->statusLabel().($s->locked ? '・確定' : '').($late ? '・遅れ' : '')];
            }
            $stops = [];
            foreach (ResourceStop::where('resource_id', $m->id)->where('to_at', '>=', $winStart)->where('from_at', '<=', $winEnd)->get() as $st) {
                $l = $pos($st->from_at);
                $stops[] = ['id' => $st->id, 'left' => round($l, 3), 'width' => round(max(0.25, $pos($st->to_at) - $l), 3), 'tip' => '止める: '.$st->from_at->format('n/j H:i').'〜'.$st->to_at->format('n/j H:i').($st->reason ? '（'.$st->reason.'）' : '')];
            }
            // その機械が動いていない時間（横軸の中で）。稼働が機械ごとに違うときに、灰色にする
            $off = [];
            foreach ($dayList as $i => $day) {
                $at = $axisStart;
                foreach (array_merge($cals[$m->id]->windows($day), [[$axisEnd, $axisEnd]]) as [$a, $b]) {
                    $a = max($axisStart, min($axisEnd, $a));
                    if ($a > $at) {
                        $off[] = ['left' => round(($i * $span + $at - $axisStart) / $total * 100, 3), 'width' => round(($a - $at) / $total * 100, 3)];
                    }
                    $at = max($at, min($axisEnd, $b));
                }
            }
            $rows[] = ['machine' => $m, 'bars' => $bars, 'stops' => $stops, 'off' => $off, 'pattern' => $m->work_pattern_id ? $m->workPattern?->name : null];
        }
        // 人・金型の行（いつ、どの工程が使うか。見るだけ）
        foreach (\App\Models\SideResource::where('active', true)->orderBy('sort')->orderBy('id')->get() as $t) {
            $bars = [];
            foreach ($steps->filter(fn ($s) => in_array($t->id, $s->sideIds(), true)) as $s) {
                $l = $pos($s->plan_start);
                $r = max($l + 0.25, $pos($s->plan_end));
                $bars[] = ['drag' => false, 'id' => $s->id, 'left' => round($l, 3), 'width' => round(min(100, $r) - $l, 3), 'no' => $s->order->no, 'name' => $s->name, 'item' => $s->order->item_name,
                    'status' => $s->status, 'locked' => $s->locked, 'late' => false, 'moved' => $changed->has($s->id), 'hl' => $this->order && $s->order->no === $this->order,
                    'tip' => $t->name.'｜'.$s->order->no.' '.$s->name.'｜'.$s->plan_start->format('n/j H:i').'〜'.$s->plan_end->format('n/j H:i')];
            }
            $rows[] = ['machine' => (object) ['id' => $t->id, 'name' => $t->name, 'code' => $t->kindLabel().($t->capacity > 1 ? '・同時に '.$t->capacity : ''), 'kind' => 'side'], 'bars' => $bars, 'stops' => []];
        }

        $run = $this->run ? PlanRun::find($this->run) : null;
        $changes = $run ? $run->changes()->with(['step.order', 'step.resource'])->get()->sortBy(fn ($c) => [$c->step?->resource?->sort ?? 0, $c->after_start])->values() : collect();
        $late = Order::with(['steps.lot', 'customer', 'lots', 'packages'])->whereIn('status', ['open', 'making'])->get()->flatMap(fn (Order $o) => $o->parts())->filter(fn (Order $o) => $o->isLate())->values();
        $nowPos = now()->between($winStart, $winEnd) ? round($pos(now()), 3) : null;

        return ['dayList' => $dayList, 'rows' => $rows, 'planRun' => $run, 'changes' => $changes, 'late' => $late, 'nowPos' => $nowPos,
            'pickedStep' => $this->picked ? OrderStep::with(['order.customer', 'resource'])->find($this->picked) : null,
            'engine' => app(Planner::class)->engineName(), 'canPlan' => (bool) auth()->user()?->canPlan(), 'machineNames' => Machine::pluck('name', 'id'), 'sideNames' => \App\Models\SideResource::pluck('name', 'id'),
            'moveMachines' => $this->picked && ($ps = OrderStep::find($this->picked)) ? Machine::whereIn('id', $ps->candidates())->orderBy('sort')->pluck('name', 'id') : collect(),
            'hours' => sprintf('%02d:%02d〜%02d:%02d', intdiv($axisStart, 60), $axisStart % 60, intdiv($axisEnd, 60), $axisEnd % 60)];
    }
}
