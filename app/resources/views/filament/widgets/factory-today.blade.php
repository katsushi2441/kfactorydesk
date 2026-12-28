<x-filament-widgets::widget>
    @php
        $card = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px 16px';
        $line = function ($r) {
            $o = $r['o'];
            $state = $o->status === 'shipped' ? '<span style="color:#64748b">出荷済み</span>'
                : ($o->status === 'made' ? ($r['racks']->isEmpty() ? '<span style="color:#b45309">完成・棚に入っていない</span>' : '<b style="color:#0f766e">棚 '.e($r['racks']->keys()->implode('・')).'</b>')
                : '<span style="color:'.($r['late'] ? '#b91c1c;font-weight:700' : '#475569').'">'.e($o->statusLabel()).($r['next'] ? '（次: '.e($r['next']->name).'）' : '').($r['late'] ? '・遅れ' : '').'</span>');
            return '<div style="display:flex;gap:8px;padding:5px 0;border-top:1px solid #f1f5f9;font-size:13.5px"><a href="'.e(url('/admin/orders/'.$o->id.'/edit')).'" style="font-weight:700;text-decoration:underline;white-space:nowrap">'.e($o->partLabel()).'</a>'
                .'<span style="flex:1">'.e($o->item_name).' <span style="color:#94a3b8">'.e($o->customer?->name ?? '').'</span></span><span style="white-space:nowrap">'.$state.'</span></div>';
        };
    @endphp
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px">
        <div style="{{ $card }}">
            <div style="font-weight:800">今日の出荷 <span style="font-weight:400;color:#64748b;font-size:13px">{{ $ship->count() }} 件・{{ $ship->sum('boxes') }} 箱</span>
                <a href="{{ url('/admin/shipments') }}" style="float:right;font-size:13px;color:#0a9a8f;text-decoration:underline">出荷の予定</a></div>
            @forelse ($ship as $r) {!! $line($r) !!} @empty <div style="color:#94a3b8;font-size:13.5px;padding-top:6px">今日の出荷予定はありません。</div> @endforelse
            @if ($overdue > 0)<div style="margin-top:8px;font-size:13.5px;color:#b91c1c;font-weight:700">出荷予定日を過ぎて積み込んでいない受注が {{ $overdue }} 件あります。</div>@endif
        </div>
        <div style="{{ $card }}">
            <div style="font-weight:800">次の出荷 @if($nextDay)<span style="font-weight:400;color:#64748b;font-size:13px">{{ $nextDay->format('n/j') }}・{{ $next->count() }} 件・{{ $next->sum('boxes') }} 箱</span>@endif</div>
            @forelse ($next as $r) {!! $line($r) !!} @empty <div style="color:#94a3b8;font-size:13.5px;padding-top:6px">この先の出荷予定はありません。</div> @endforelse
        </div>
        <div style="{{ $card }}">
            <div style="font-weight:800">計画 <a href="{{ url('/admin/plan-board') }}" style="float:right;font-size:13px;color:#0a9a8f;text-decoration:underline">計画ボード</a></div>
            @if ($run)
                <div style="font-size:13.5px;padding-top:6px;color:#475569">直近の組み直し: {{ $run->at->format('n/j H:i') }}（{{ $run->engineLabel() }}・{{ $run->user_name ?? '—' }}）@if($run->status === 'done') 動いた工程 {{ $run->steps_moved }} 件 @else <b style="color:#b91c1c">失敗</b> @endif</div>
            @endif
            @if ($late->isEmpty())
                <div style="font-size:13.5px;padding-top:6px;color:#0f766e">期限に遅れる受注はありません。</div>
            @else
                <div style="font-size:13.5px;padding-top:6px;color:#b91c1c;font-weight:700">このままだと期限に遅れる受注 {{ $late->count() }} 件</div>
                @foreach ($late->take(6) as $o)
                    <div style="font-size:13.5px;padding:4px 0;border-top:1px solid #f1f5f9"><a href="{{ url('/admin/plan-board?order='.$o->no) }}" style="font-weight:700;text-decoration:underline">{{ $o->no }}</a> {{ $o->item_name }}
                        <span style="color:#64748b">計画 {{ $o->planEnd()?->format('n/j H:i') }}・期限 {{ $o->deadline()->format('n/j H:i') }}</span></div>
                @endforeach
            @endif
            <div style="font-weight:700;font-size:13.5px;margin-top:10px">いま着手している工程 {{ $started->count() }} 件</div>
            @foreach ($started as $s)
                <div style="font-size:13.5px;padding:4px 0;border-top:1px solid #f1f5f9">{{ $s->resource?->name }}: <b>{{ $s->order->no }}</b> {{ $s->name }} <span style="color:#64748b">{{ $s->actual_start?->format('n/j H:i') }}〜</span></div>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
