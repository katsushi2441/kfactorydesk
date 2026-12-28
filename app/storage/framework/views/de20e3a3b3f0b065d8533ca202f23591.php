<?php if (isset($component)) { $__componentOriginal166a02a7c5ef5a9331faf66fa665c256 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal166a02a7c5ef5a9331faf66fa665c256 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'filament-panels::components.page.index','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('filament-panels::page'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::processComponentKey($component); ?>

    <?php
        $btn = 'border:1px solid #cbd5e1;border-radius:8px;padding:6px 12px;background:#fff;font-size:14px';
        $dows = ['日', '月', '火', '水', '木', '金', '土'];
        $td = 'padding:7px 8px;border-bottom:1px solid #eef2f7;vertical-align:top';
    ?>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <button type="button" wire:click="shift(-7)" style="<?php echo e($btn); ?>">← 前の週</button>
        <button type="button" wire:click="today" style="<?php echo e($btn); ?>">今日から</button>
        <button type="button" wire:click="shift(7)" style="<?php echo e($btn); ?>">次の週 →</button>
        <input type="date" wire:model.live="from" style="<?php echo e($btn); ?>">
        <span style="font-size:13px;color:#64748b"><?php echo e($fromDate->format('n/j')); ?>〜<?php echo e($toDate->format('n/j')); ?> の出荷予定</span>
    </div>

    <?php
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
                $h .= '<tr><td style="'.$td.';font-weight:700;white-space:nowrap"><a href="'.e(url('/admin/orders/'.$o->id.'/edit')).'" style="text-decoration:underline">'.e($o->no).'</a></td>'
                    .'<td style="'.$td.'">'.e($o->customer?->name ?? '—').'<div>'.e($o->item_name).'</div></td>'
                    .'<td style="'.$td.';text-align:right;white-space:nowrap">'.number_format($o->quantity).' '.e($o->unit).'</td>'
                    .'<td style="'.$td.';white-space:nowrap">'.e($o->carrier ?? '—').'</td>'
                    .'<td style="'.$td.'">'.$make.'</td><td style="'.$td.'">'.$racks.'</td><td style="'.$td.';white-space:nowrap">'.$ship.'</td></tr>';
            }
            return $h.'</table></div>';
        };
    ?>

    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($overdue->isNotEmpty()): ?>
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:12px 14px">
            <div style="font-weight:700;color:#7f1d1d;margin-bottom:6px">出荷予定日を過ぎて、まだ積み込んでいない受注 <?php echo e($overdue->count()); ?> 件</div>
            <?php echo $table($overdue); ?>

        </div>
    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php for($d = $fromDate->copy(); $d->lte($toDate); $d->addDay()): ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
        <?php $rows = $byDay[$d->toDateString()] ?? collect(); ?>
        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($rows->isNotEmpty()): ?>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:12px 14px">
                <div style="font-weight:700;margin-bottom:6px;<?php echo e($d->isToday() ? 'color:#0f766e' : ''); ?>"><?php echo e($d->format('n/j')); ?>（<?php echo e($dows[$d->dayOfWeek]); ?>）<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($d->isToday()): ?> 今日<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <span style="font-weight:400;color:#64748b;font-size:13px">・<?php echo e($rows->count()); ?> 件・<?php echo e($rows->sum('boxes')); ?> 箱</span></div>
                <?php echo $table($rows); ?>

            </div>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endfor; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($byDay->isEmpty() && $overdue->isEmpty()): ?>
        <div style="color:#64748b">この期間の出荷予定はありません。</div>
    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal166a02a7c5ef5a9331faf66fa665c256)): ?>
<?php $attributes = $__attributesOriginal166a02a7c5ef5a9331faf66fa665c256; ?>
<?php unset($__attributesOriginal166a02a7c5ef5a9331faf66fa665c256); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal166a02a7c5ef5a9331faf66fa665c256)): ?>
<?php $component = $__componentOriginal166a02a7c5ef5a9331faf66fa665c256; ?>
<?php unset($__componentOriginal166a02a7c5ef5a9331faf66fa665c256); ?>
<?php endif; ?>
<?php /**PATH /app/resources/views/filament/pages/shipments.blade.php ENDPATH**/ ?>