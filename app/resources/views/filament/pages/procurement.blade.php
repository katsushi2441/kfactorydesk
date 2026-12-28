<x-filament-panels::page>
    @php
        $n = fn ($v) => \App\Models\Material::num((float) $v);
        $box = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:12px 14px';
        $th = 'padding:7px 8px;border-bottom:2px solid #e2e8f0;white-space:nowrap;text-align:left';
        $td = 'padding:7px 8px;border-bottom:1px solid #eef2f7;vertical-align:top';
        $btn = 'border:1px solid #0f766e;border-radius:8px;padding:4px 10px;background:#fff;color:#0f766e;font-size:13px;font-weight:700;white-space:nowrap';
        $dows = ['日', '月', '火', '水', '木', '金', '土'];
        $day = fn ($d) => $d->format('n/j').'（'.$dows[$d->dayOfWeek].'）';
    @endphp

    <div style="{{ $box }}">
        <div style="font-weight:700;margin-bottom:6px">材料の過不足 <span style="font-weight:400;color:#64748b;font-size:13px">・在庫＋入荷の予定−これから使う数（終わっていない受注で、まだ在庫から引いていない分）</span></div>
        <div style="overflow-x:auto"><table style="width:100%;min-width:760px;border-collapse:collapse;font-size:13.5px">
            <tr style="background:#f8fafc;color:#475569">
                @foreach (['材料', '在庫', '入荷の予定', 'これから使う', '過不足', '仕入先・入るまで'] as $i => $c)<th style="{{ $th }};{{ $i >= 1 && $i <= 4 ? 'text-align:right' : '' }}">{{ $c }}</th>@endforeach
            </tr>
            @forelse ($rows as $r)
                <tr>
                    <td style="{{ $td }}"><b>{{ $r['m']->code }}</b> {{ $r['m']->name }}</td>
                    <td style="{{ $td }};text-align:right;white-space:nowrap;{{ $r['m']->on_hand < 0 ? 'color:#b91c1c;font-weight:700' : '' }}">{{ $n($r['m']->on_hand) }} {{ $r['m']->unit }}@if ($r['m']->on_hand < 0)<div style="font-size:12px">在庫の数を確かめてください</div>@endif</td>
                    <td style="{{ $td }};text-align:right;white-space:nowrap">{{ $n($r['incoming']) }}</td>
                    <td style="{{ $td }};text-align:right;white-space:nowrap">{{ $n($r['need']) }}</td>
                    <td style="{{ $td }};text-align:right;white-space:nowrap;font-weight:700;color:{{ $r['balance'] < 0 ? '#b91c1c' : '#0f766e' }}">{{ $r['balance'] < 0 ? '足りない ' : '' }}{{ $n(abs($r['balance'])) }}</td>
                    <td style="{{ $td }}">{{ $r['m']->supplier ?? '—' }}<span style="color:#64748b">・{{ $r['m']->lead_days }} 日</span></td>
                </tr>
            @empty
                <tr><td colspan="6" style="{{ $td }};color:#64748b">材料がまだありません。「マスタ」の「材料」で入れてください。</td></tr>
            @endforelse
        </table></div>
    </div>

    <div style="{{ $box }}">
        <div style="font-weight:700;margin-bottom:6px">発注の案
            @if ($planRun)<span style="font-weight:400;color:#64748b;font-size:13px">・{{ $planRun->at->format('n/j H:i') }} の組み直し（{{ $planRun->engineLabel() }}）</span>@endif</div>
        @if ($plans->isNotEmpty())
            <div style="overflow-x:auto"><table style="width:100%;min-width:760px;border-collapse:collapse;font-size:13.5px">
                <tr style="background:#f8fafc;color:#475569">@foreach (['材料', '数', '発注する日', '入る日', 'どの受注の分', ''] as $i => $c)<th style="{{ $th }};{{ $i === 1 ? 'text-align:right' : '' }}">{{ $c }}</th>@endforeach</tr>
                @foreach ($plans as $p)
                    @php $due = $p->order_at->lte(now()->endOfDay()); @endphp
                    <tr>
                        <td style="{{ $td }}"><b>{{ $p->material->code }}</b> {{ $p->material->name }}</td>
                        <td style="{{ $td }};text-align:right;white-space:nowrap">{{ $n($p->quantity) }} {{ $p->material->unit }}</td>
                        <td style="{{ $td }};white-space:nowrap;{{ $due ? 'color:#b91c1c;font-weight:700' : '' }}">{{ $day($p->order_at) }}{{ $due ? '・今日じゅうに' : '' }}</td>
                        <td style="{{ $td }};white-space:nowrap">{{ $day($p->arrive_at) }}</td>
                        <td style="{{ $td }}">@foreach (($p->orders ?? []) as $no => $q)<span style="display:inline-block;background:#f1f5f9;border-radius:6px;padding:1px 7px;margin:0 4px 3px 0"><b>{{ $no }}</b><span style="color:#475569"> {{ $n($q) }}</span></span>@endforeach</td>
                        <td style="{{ $td }};text-align:right">@if ($canAct)<button type="button" wire:click="adopt({{ $p->id }})" style="{{ $btn }}">発注して、入荷の予定にする</button>@endif</td>
                    </tr>
                @endforeach
            </table></div>
            <p style="font-size:12.5px;color:#64748b;margin-top:6px">計画は、この案のとおりに材料が入るものとして組んであります。発注したら「入荷の予定にする」を押してください。次の組み直しから、発注済みとして数えます。</p>
        @elseif (in_array($planRun?->engine, ['frepple', 'frepple_ortools'], true))
            <p style="font-size:13.5px;color:#0f766e">いまの計画では、発注が要る材料はありません。</p>
        @else
            <p style="font-size:13.5px;color:#475569">内蔵のエンジンは、材料を見ずに計画します。足りるかどうかは、上の表の過不足で確かめてください。<br>計画のエンジンを frePPLe＋OR-Tools（か frePPLe）にすると、材料が入る日に合わせて工程を置き、足りない分を「いつまでに・いくつ発注するか」の案にして、ここに出します。</p>
        @endif
    </div>

    <div style="{{ $box }}">
        <div style="font-weight:700;margin-bottom:6px">入荷の予定（発注済み）</div>
        @if ($arrivals->isNotEmpty())
            <div style="overflow-x:auto"><table style="width:100%;min-width:640px;border-collapse:collapse;font-size:13.5px">
                <tr style="background:#f8fafc;color:#475569">@foreach (['入る日', '材料', '数', 'メモ', ''] as $i => $c)<th style="{{ $th }};{{ $i === 2 ? 'text-align:right' : '' }}">{{ $c }}</th>@endforeach</tr>
                @foreach ($arrivals as $a)
                    @php $over = $a->due_date->lt(now()->startOfDay()); @endphp
                    <tr>
                        <td style="{{ $td }};white-space:nowrap;{{ $over ? 'color:#b45309;font-weight:700' : '' }}">{{ $day($a->due_date) }}{{ $over ? '・予定の日を過ぎた' : '' }}</td>
                        <td style="{{ $td }}"><b>{{ $a->material->code }}</b> {{ $a->material->name }}</td>
                        <td style="{{ $td }};text-align:right;white-space:nowrap">{{ $n($a->quantity) }} {{ $a->material->unit }}</td>
                        <td style="{{ $td }};color:#475569">{{ $a->note }}</td>
                        <td style="{{ $td }};text-align:right">@if ($canAct)<button type="button" wire:click="receive({{ $a->id }})" wire:confirm="受け入れて、在庫に足しますか" style="{{ $btn }}">受け入れる</button>@endif</td>
                    </tr>
                @endforeach
            </table></div>
        @else
            <p style="font-size:13.5px;color:#64748b">入荷の予定はありません。</p>
        @endif
    </div>
</x-filament-panels::page>
