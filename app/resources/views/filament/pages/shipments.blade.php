<x-filament-panels::page>
    @php
        $btn = 'border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff;font-size:14px';
        $dows = ['日', '月', '火', '水', '木', '金', '土'];
        $td = 'padding:7px 8px;border-bottom:1px solid #eef2f7;vertical-align:top';
    @endphp
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <button type="button" wire:click="shift(-7)" style="{{ $btn }}">← 前の週</button>
        <button type="button" wire:click="today" style="{{ $btn }}">今日から</button>
        <button type="button" wire:click="shift(7)" style="{{ $btn }}">次の週 →</button>
        <input type="date" wire:model.live="from" style="{{ $btn }}">
        <span style="font-size:13px;color:#64748b">{{ $fromDate->format('n/j') }}〜{{ $toDate->format('n/j') }} の出荷予定</span>
    </div>

    @php
        $table = function ($rows) use ($td) {
            $h = '<div style="overflow-x:auto"><table style="width:100%;min-width:860px;border-collapse:collapse;font-size:13.5px"><tr style="background:#f8fafc;color:#475569;text-align:left">';
            foreach (['受注番号', '得意先・品名', '数量', '運送便', '製造', '棚（箱の数）', '積み込み'] as $c) {
                $h .= '<th style="padding:7px 8px;border-bottom:2px solid #e2e8f0;white-space:nowrap">'.$c.'</th>';
            }
            $h .= '</tr>';
            foreach ($rows as $r) {
                $o = $r['o'];
                $make = match (true) {
                    $o->status === 'shipped' => '<span style="color:#64748b">出荷済み</span>',
                    $o->status === 'made' => '<b style="color:#0f766e">完成</b>',
                    default => e($o->statusLabel()).($r['next'] ? '<div style="font-size:12px;color:#64748b">次: '.e($r['next']->name).'（'.e($r['next']->statusLabel()).'）</div>' : '')
                        .($r['plan_end'] ? '<div style="font-size:12px;color:'.($r['late'] ? '#b91c1c;font-weight:700' : '#64748b').'">計画の終わり '.$r['plan_end']->format('n/j H:i').($r['late'] ? '・遅れ' : '').'</div>' : ''),
                };
                $racks = $r['racks']->map(fn ($n, $code) => '<span style="display:inline-block;background:#ecfeff;border:1px solid #a5f3fc;border-radius:6px;padding:1px 7px;margin:0 4px 3px 0;font-weight:700">'.e($code).'<span style="font-weight:400;color:#475569"> ×'.$n.'</span></span>')->implode('');
                if ($racks === '') {
                    $racks = $o->status === 'shipped' ? '<span style="color:#94a3b8">—</span>' : ($o->status === 'made' ? '<span style="color:#b45309">完成したが棚に入っていない</span>' : '<span style="color:#94a3b8">まだ無い</span>');
                } elseif ($r['in_rack'] + $r['shipped'] < $r['boxes']) {
                    $racks .= '<div style="font-size:12px;color:#b45309">'.($r['boxes'] - $r['in_rack'] - $r['shipped']).' 箱が棚に入っていない</div>';
                }
                $ship = $r['shipped'] >= $r['boxes'] && $r['boxes'] > 0 && $o->status === 'shipped' ? '<b style="color:#0f766e">済み</b>' : $r['shipped'].' / '.$r['boxes'].' 箱';
                $h .= '<tr><td style="'.$td.';font-weight:700;white-space:nowrap"><a href="'.e(url('/admin/orders/'.$o->id.'/edit')).'" style="text-decoration:underline">'.e($o->no).'</a>'.($r['lot'] ? '<div style="font-size:12px;font-weight:600;color:#0f766e">'.e($r['lot']).'（分納）</div>' : '').'</td>'
                    .'<td style="'.$td.'">'.e($o->customer?->name ?? '—').'<div>'.e($o->item_name).'</div></td>'
                    .'<td style="'.$td.';text-align:right;white-space:nowrap">'.number_format($o->quantity).' '.e($o->unit).'</td>'
                    .'<td style="'.$td.';white-space:nowrap">'.e($o->carrier ?? '—').'</td>'
                    .'<td style="'.$td.'">'.$make.'</td><td style="'.$td.'">'.$racks.'</td><td style="'.$td.';white-space:nowrap">'.$ship.'</td></tr>';
            }
            return $h.'</table></div>';
        };
    @endphp

    @if ($overdue->isNotEmpty())
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:12px 14px">
            <div style="font-weight:700;color:#7f1d1d;margin-bottom:6px">出荷予定日を過ぎて、まだ積み込んでいない受注 {{ $overdue->count() }} 件</div>
            {!! $table($overdue) !!}
        </div>
    @endif

    @for ($d = $fromDate->copy(); $d->lte($toDate); $d->addDay())
        @php $rows = $byDay[$d->toDateString()] ?? collect(); @endphp
        @if ($rows->isNotEmpty())
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:12px 14px">
                <div style="font-weight:700;margin-bottom:6px;{{ $d->isToday() ? 'color:#0f766e' : '' }}">{{ $d->format('n/j') }}（{{ $dows[$d->dayOfWeek] }}）@if($d->isToday()) 今日@endif
                    <span style="font-weight:400;color:#64748b;font-size:13px">・{{ $rows->count() }} 件・{{ $rows->sum('boxes') }} 箱</span></div>
                {!! $table($rows) !!}
            </div>
        @endif
    @endfor
    @if ($byDay->isEmpty() && $overdue->isEmpty())
        <div style="color:#64748b">この期間の出荷予定はありません。</div>
    @endif
</x-filament-panels::page>
