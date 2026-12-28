<x-filament-panels::page>
    @php
        $btn = 'border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff;font-size:14px';
        $dows = ['日', '月', '火', '水', '木', '金', '土'];
        $n = max(1, count($dayList));
        $color = function ($b) {
            if ($b['status'] === 'done') return ['#e2e8f0', '#475569'];
            if ($b['late']) return ['#fecaca', '#7f1d1d'];
            if ($b['status'] === 'started') return ['#bfdbfe', '#1e3a8a'];
            return ['#99f6e4', '#134e4a'];
        };
    @endphp
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <button type="button" wire:click="shift(-7)" style="{{ $btn }}">← 前の週</button>
        <button type="button" wire:click="today" style="{{ $btn }}">今日から</button>
        <button type="button" wire:click="shift(7)" style="{{ $btn }}">次の週 →</button>
        <input type="date" wire:model.live="from" style="{{ $btn }}">
        <input type="text" wire:model.live.debounce.500ms="order" placeholder="受注番号で目立たせる" style="{{ $btn }};width:190px">
        <span style="margin-left:auto;font-size:13px;color:#64748b">稼働 {{ $hours }}・いつもの計画のエンジン: <b>{{ \App\Models\PlanRun::ENGINES[$engine] }}</b></span>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:12px;font-size:12.5px;color:#475569">
        <span><i style="display:inline-block;width:14px;height:10px;background:#99f6e4;border-radius:3px"></i> まだ</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#bfdbfe;border-radius:3px"></i> 着手</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#e2e8f0;border-radius:3px"></i> 完了</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#fecaca;border-radius:3px"></i> 期限に遅れる受注</span>
        <span><i style="display:inline-block;width:14px;height:10px;border:2px solid #0f766e;border-radius:3px"></i> 確定（動かさない）</span>
        <span><i style="display:inline-block;width:14px;height:10px;border-bottom:3px solid #f59e0b"></i> 直近の組み直しで動いた</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:repeating-linear-gradient(45deg,#cbd5e1,#cbd5e1 3px,#f1f5f9 3px,#f1f5f9 6px)"></i> 機械を止める時間</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#e2e8f0"></i> その機械が動いていない時間</span>
    </div>

    @if ($canPlan)
        <div style="font-size:12.5px;color:#475569">「まだ」の帯は、つかんで動かせます（左右＝時刻・上下＝代わりに使える機械）。落とした位置で確定にして、まわりを組み直します。
            <span wire:loading wire:target="moveStep,moveTo" style="color:#c2410c;font-weight:700">　組み直しています…</span></div>
    @endif
    <div style="overflow-x:auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px"
        x-data="{
            d: null, dragged: false,
            down(e) {
                const el = e.target.closest('[data-drag]');
                if (!el || e.button !== 0) return;
                this.d = { el, x: e.clientX, y: e.clientY, on: false };
            },
            move(e) {
                const d = this.d; if (!d) return;
                const dx = e.clientX - d.x, dy = e.clientY - d.y;
                if (!d.on && Math.abs(dx) + Math.abs(dy) < 6) return;
                d.on = true;
                d.el.style.transform = `translate(${dx}px, ${dy}px)`; d.el.style.zIndex = 9; d.el.style.opacity = .85; d.el.style.pointerEvents = 'none';
                e.preventDefault();
            },
            up(e) {
                const d = this.d; this.d = null;
                if (!d || !d.on) return;
                this.dragged = true; setTimeout(() => this.dragged = false, 50);
                const row = [...$el.querySelectorAll('[data-row]')].find(x => { const b = x.getBoundingClientRect(); return e.clientY >= b.top && e.clientY <= b.bottom; });
                const r = d.el.getBoundingClientRect();
                const back = () => { d.el.style.transform = ''; d.el.style.zIndex = ''; d.el.style.opacity = ''; d.el.style.pointerEvents = ''; };
                if (!row) return back();
                const box = row.getBoundingClientRect();
                $wire.moveStep(Number(d.el.dataset.drag), Number(row.dataset.row), (r.left - box.left) / box.width * 100).then(back);
            },
        }"
        @if ($canPlan) x-on:pointerdown="down($event)" x-on:pointermove.window="move($event)" x-on:pointerup.window="up($event)" x-on:click.capture="if (dragged) { $event.stopImmediatePropagation(); $event.preventDefault(); }" @endif>
        <div style="min-width:980px">
            <div style="display:flex;border-bottom:2px solid #e2e8f0;background:#f8fafc;font-size:13px;color:#475569">
                <div style="width:150px;flex:none;padding:7px 10px;font-weight:700">機械</div>
                <div style="flex:1;display:flex">
                    @foreach ($dayList as $d)
                        <div style="flex:1;padding:7px 4px;text-align:center;border-left:1px solid #e2e8f0;{{ $d->isToday() ? 'background:#ecfeff;font-weight:700;color:#0f766e' : '' }}">{{ $d->format('n/j') }}（{{ $dows[$d->dayOfWeek] }}）</div>
                    @endforeach
                </div>
            </div>
            @foreach ($rows as $row)
                <div style="display:flex;border-bottom:1px solid #eef2f7">
                    <div style="width:150px;flex:none;padding:10px;font-size:13.5px"><b>{{ $row['machine']->name }}</b><div style="font-size:11.5px;color:#94a3b8">{{ $row['machine']->code }}@if($row['machine']->kind === 'outside')・外注@endif@if (! empty($row['pattern']))・{{ $row['pattern'] }}@endif</div></div>
                    <div @if ($row['machine']->kind === 'side') data-side-row="{{ $row['machine']->id }}" @else data-row="{{ $row['machine']->id }}" @endif style="flex:1;{{ $row['machine']->kind === 'side' ? 'background-color:#fffbeb;' : '' }}position:relative;height:54px;background-image:linear-gradient(to right,#e2e8f0 1px,transparent 1px);background-size:{{ 100 / $n }}% 100%">
                        @foreach ($row['off'] ?? [] as $x)
                            <div title="この機械が動いていない時間" style="position:absolute;top:0;bottom:0;left:{{ $x['left'] }}%;width:{{ $x['width'] }}%;background:#e2e8f0;opacity:.75"></div>
                        @endforeach
                        @foreach ($row['stops'] as $st)
                            <div title="{{ $st['tip'] }}" style="position:absolute;top:0;bottom:0;left:{{ $st['left'] }}%;width:{{ $st['width'] }}%;background:repeating-linear-gradient(45deg,#cbd5e1,#cbd5e1 4px,#f1f5f9 4px,#f1f5f9 8px);opacity:.85">
                                @if ($canPlan)<button type="button" wire:click="removeStop({{ $st['id'] }})" wire:confirm="この止める時間を消しますか" title="消す" style="position:absolute;top:1px;right:2px;font-size:11px;color:#475569;background:#fff;border-radius:4px;padding:0 4px">×</button>@endif
                            </div>
                        @endforeach
                        @if ($nowPos !== null)<div style="position:absolute;top:0;bottom:0;left:{{ $nowPos }}%;width:2px;background:#ef4444;z-index:3" title="いま"></div>@endif
                        @foreach ($row['bars'] as $i => $b)
                            @php [$bg, $fg] = $color($b); $sel = $picked === $b['id']; @endphp
                            <button type="button" wire:click="pick({{ $b['id'] }})" title="{{ $b['tip'] }}" wire:key="bar-{{ $b['id'] }}-{{ $b['left'] }}-{{ $row['machine']->kind }}{{ $row['machine']->id }}" @if ($canPlan && $b['drag']) data-drag="{{ $b['id'] }}" @endif
                                style="touch-action:none;{{ $canPlan && $b['drag'] ? 'cursor:grab;' : '' }}position:absolute;top:{{ in_array($row['machine']->kind, ['outside', 'side'], true) ? 6 + ($i % 3) * 15 : 9 }}px;height:{{ in_array($row['machine']->kind, ['outside', 'side'], true) ? 13 : 36 }}px;left:{{ $b['left'] }}%;width:{{ $b['width'] }}%;background:{{ $bg }};color:{{ $fg }};border-radius:5px;overflow:hidden;white-space:nowrap;font-size:11px;line-height:1.25;text-align:left;padding:1px 4px;z-index:2;
                                border:{{ $b['locked'] ? '2px solid #0f766e' : '1px solid rgba(15,23,42,.18)' }};{{ $b['moved'] ? 'border-bottom:3px solid #f59e0b;' : '' }}{{ $sel || $b['hl'] ? 'outline:3px solid #f97316;outline-offset:1px;z-index:4;' : '' }}">
                                <b>{{ substr($b['no'], -4) }}</b> {{ $b['name'] }}@if(! in_array($row['machine']->kind, ['outside', 'side'], true))<br>{{ $b['item'] }}@endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    @if ($pickedStep)
        <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:12px 16px;display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;font-size:14px">
            <div><b>{{ $pickedStep->order->no }}</b> {{ $pickedStep->order->item_name }}（{{ $pickedStep->order->customer?->name }}）</div>
            <div>工程 <b>{{ $pickedStep->name }}</b>・{{ $pickedStep->resource?->name }}・{{ $pickedStep->minutes() }} 分@if ($pickedStep->sideIds())・使う人・金型: {{ collect($pickedStep->sideIds())->map(fn ($id) => $sideNames[$id] ?? null)->filter()->implode('、') }}@endif</div>
            <div>計画 {{ $pickedStep->plan_start?->format('n/j H:i') }}〜{{ $pickedStep->plan_end?->format('n/j H:i') }}</div>
            <div>期限 {{ $pickedStep->part()->deadline()->format('n/j H:i') }}</div>
            <div>{{ $pickedStep->statusLabel() }}@if($pickedStep->locked)・確定@endif</div>
            <div style="margin-left:auto;display:flex;gap:8px">
                @if ($canPlan && $pickedStep->status === 'todo')
                    <button type="button" wire:click="toggleLock" style="{{ $btn }};border-color:#0f766e;color:#0f766e;font-weight:700">{{ $pickedStep->locked ? '確定を外す' : '確定にする（動かさない）' }}</button>
                @endif
                <a href="{{ url('/admin/orders/'.$pickedStep->order_id.'/edit') }}" style="{{ $btn }}">受注を開く</a>
            </div>
            @if ($canPlan && $pickedStep->status === 'todo' && $pickedStep->plan_start)
                <div style="flex-basis:100%;display:flex;flex-wrap:wrap;gap:8px;align-items:center;border-top:1px dashed #fed7aa;padding-top:10px">
                    <b>手で動かす</b>
                    @if ($moveMachines->count() > 1)
                        <select wire:model="moveMachine" data-move-machine style="{{ $btn }}">
                            @foreach ($moveMachines as $mid => $mname)<option value="{{ $mid }}">{{ $mname }}</option>@endforeach
                        </select>
                    @endif
                    <input type="datetime-local" wire:model="moveAt" data-move-at step="600" style="{{ $btn }}">
                    <button type="button" wire:click="moveTo" style="{{ $btn }};background:#0f766e;color:#fff;border-color:#0f766e;font-weight:700">ここに置いて組み直す</button>
                    <span style="font-size:12.5px;color:#9a3412">置いた工程は確定になり、ほかの工程がよけます。</span>
                </div>
            @endif
        </div>
    @endif

    @if ($late->isNotEmpty())
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:12px 16px;font-size:14px;color:#7f1d1d">
            <b>このままだと期限に遅れる受注 {{ $late->count() }} 件</b>
            <ul style="margin:6px 0 0;padding-left:18px">
                @foreach ($late as $o)
                    <li><a href="{{ url('/admin/plan-board?order='.$o->no) }}" style="text-decoration:underline">{{ $o->partLabel() }}</a> {{ $o->item_name }}（{{ $o->customer?->name }}）: 計画の終わり {{ $o->planEnd()?->format('n/j H:i') }}・期限 {{ $o->deadline()->format('n/j H:i') }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px 16px">
        @if (! $planRun)
            <div style="color:#64748b;font-size:14px">まだ組み直していません。右上の「組み直す」で計画を作ります。</div>
        @else
            <div style="font-size:14px;margin-bottom:8px"><b>{{ $planRun->at->format('n/j H:i') }} の組み直し</b>（{{ $planRun->engineLabel() }}・{{ $planRun->user_name ?? '—' }}）@if($planRun->reason)・理由: {{ $planRun->reason }}@endif
                ・工程 {{ $planRun->steps_total }} 件のうち <b>動いた {{ $planRun->steps_moved }} 件</b>・遅れる受注 {{ $planRun->orders_late }} 件@if ($planRun->mode)・{{ \App\Models\PlanRun::MODES[$planRun->mode] ?? $planRun->mode }}@endif
                @if ($planRun->setup_minutes !== null && $planRun->setup_minutes_full)・段取りの合計 {{ number_format($planRun->setup_minutes) }} 分@if ($planRun->setup_minutes < $planRun->setup_minutes_full)（同じ組を続けて {{ number_format($planRun->setup_minutes_full - $planRun->setup_minutes) }} 分 減った）@endif @endif
                @if ($planRun->message)<div style="font-size:12.5px;color:#b45309">{{ $planRun->message }}</div>@endif
                <a href="{{ url('/admin/plan-runs') }}" style="margin-left:8px;color:#0a9a8f;text-decoration:underline">前の組み直しを見る</a></div>
            @if ($changes->isEmpty())
                <div style="color:#64748b;font-size:14px">動いた工程はありません。</div>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;min-width:760px;border-collapse:collapse;font-size:13.5px">
                        <tr style="background:#f8fafc;color:#475569;text-align:left">
                            @foreach (['機械', '受注番号', '品名', '工程', '前', '後', 'ずれ'] as $h)<th style="padding:7px;border-bottom:2px solid #e2e8f0;white-space:nowrap">{{ $h }}</th>@endforeach
                        </tr>
                        @foreach ($changes as $c)
                            @php $sh = $c->shiftMinutes(); @endphp
                            <tr wire:click="pick({{ $c->order_step_id }})" style="cursor:pointer;{{ $picked === $c->order_step_id ? 'background:#fff7ed' : '' }}">
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap">@if ($c->before_resource_id)<span style="color:#64748b">{{ $machineNames[$c->before_resource_id] ?? '—' }} →</span> <b style="color:#c2410c">{{ $machineNames[$c->after_resource_id] ?? '—' }}</b>@else{{ $c->step?->resource?->name }}@endif</td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;font-weight:700">{{ $c->step?->order?->no }}</td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7">{{ $c->step?->order?->item_name }}</td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap">{{ $c->step?->name }}</td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap;color:#64748b">{{ $c->before_start ? $c->before_start->format('n/j H:i').'〜'.$c->before_end?->format('n/j H:i') : '（計画なし）' }}</td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap">{{ $c->after_start?->format('n/j H:i') }}〜{{ $c->after_end?->format('n/j H:i') }}</td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap;font-weight:700;color:{{ $sh === null ? '#64748b' : ($sh > 0 ? '#b45309' : '#0f766e') }}">
                                    @if ($sh === null) 新しく入った @elseif ($sh === 0) 終わりだけ変わった @else {{ $sh > 0 ? '後ろへ' : '前へ' }} {{ abs($sh) >= 60 ? intdiv(abs($sh), 60).' 時間 ' : '' }}{{ abs($sh) % 60 }} 分@endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
