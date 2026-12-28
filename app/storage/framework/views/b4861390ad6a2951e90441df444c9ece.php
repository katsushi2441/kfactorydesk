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
        $n = fn ($v) => \App\Models\Material::num((float) $v);
        $box = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:12px 14px';
        $th = 'padding:7px 8px;border-bottom:2px solid #e2e8f0;white-space:nowrap;text-align:left';
        $td = 'padding:7px 8px;border-bottom:1px solid #eef2f7;vertical-align:top';
        $btn = 'border:1px solid #0f766e;border-radius:8px;padding:4px 10px;background:#fff;color:#0f766e;font-size:13px;font-weight:700;white-space:nowrap';
        $dows = ['日', '月', '火', '水', '木', '金', '土'];
        $day = fn ($d) => $d->format('n/j').'（'.$dows[$d->dayOfWeek].'）';
    ?>

    <div style="<?php echo e($box); ?>">
        <div style="font-weight:700;margin-bottom:6px">材料の過不足 <span style="font-weight:400;color:#64748b;font-size:13px">・在庫＋入荷の予定−これから使う数（終わっていない受注で、まだ在庫から引いていない分）</span></div>
        <div style="overflow-x:auto"><table style="width:100%;min-width:760px;border-collapse:collapse;font-size:13.5px">
            <tr style="background:#f8fafc;color:#475569">
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = ['材料', '在庫', '入荷の予定', 'これから使う', '過不足', '仕入先・入るまで']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><th style="<?php echo e($th); ?>;<?php echo e($i >= 1 && $i <= 4 ? 'text-align:right' : ''); ?>"><?php echo e($c); ?></th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
            </tr>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__empty_1 = true; $__currentLoopData = $rows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                <tr>
                    <td style="<?php echo e($td); ?>"><b><?php echo e($r['m']->code); ?></b> <?php echo e($r['m']->name); ?></td>
                    <td style="<?php echo e($td); ?>;text-align:right;white-space:nowrap;<?php echo e($r['m']->on_hand < 0 ? 'color:#b91c1c;font-weight:700' : ''); ?>"><?php echo e($n($r['m']->on_hand)); ?> <?php echo e($r['m']->unit); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($r['m']->on_hand < 0): ?><div style="font-size:12px">在庫の数を確かめてください</div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></td>
                    <td style="<?php echo e($td); ?>;text-align:right;white-space:nowrap"><?php echo e($n($r['incoming'])); ?></td>
                    <td style="<?php echo e($td); ?>;text-align:right;white-space:nowrap"><?php echo e($n($r['need'])); ?></td>
                    <td style="<?php echo e($td); ?>;text-align:right;white-space:nowrap;font-weight:700;color:<?php echo e($r['balance'] < 0 ? '#b91c1c' : '#0f766e'); ?>"><?php echo e($r['balance'] < 0 ? '足りない ' : ''); ?><?php echo e($n(abs($r['balance']))); ?></td>
                    <td style="<?php echo e($td); ?>"><?php echo e($r['m']->supplier ?? '—'); ?><span style="color:#64748b">・<?php echo e($r['m']->lead_days); ?> 日</span></td>
                </tr>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                <tr><td colspan="6" style="<?php echo e($td); ?>;color:#64748b">材料がまだありません。「マスタ」の「材料」で入れてください。</td></tr>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        </table></div>
    </div>

    <div style="<?php echo e($box); ?>">
        <div style="font-weight:700;margin-bottom:6px">発注の案
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($planRun): ?><span style="font-weight:400;color:#64748b;font-size:13px">・<?php echo e($planRun->at->format('n/j H:i')); ?> の組み直し（<?php echo e($planRun->engineLabel()); ?>）</span><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></div>
        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($plans->isNotEmpty()): ?>
            <div style="overflow-x:auto"><table style="width:100%;min-width:760px;border-collapse:collapse;font-size:13.5px">
                <tr style="background:#f8fafc;color:#475569"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = ['材料', '数', '発注する日', '入る日', 'どの受注の分', '']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><th style="<?php echo e($th); ?>;<?php echo e($i === 1 ? 'text-align:right' : ''); ?>"><?php echo e($c); ?></th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></tr>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                    <?php $due = $p->order_at->lte(now()->endOfDay()); ?>
                    <tr>
                        <td style="<?php echo e($td); ?>"><b><?php echo e($p->material->code); ?></b> <?php echo e($p->material->name); ?></td>
                        <td style="<?php echo e($td); ?>;text-align:right;white-space:nowrap"><?php echo e($n($p->quantity)); ?> <?php echo e($p->material->unit); ?></td>
                        <td style="<?php echo e($td); ?>;white-space:nowrap;<?php echo e($due ? 'color:#b91c1c;font-weight:700' : ''); ?>"><?php echo e($day($p->order_at)); ?><?php echo e($due ? '・今日じゅうに' : ''); ?></td>
                        <td style="<?php echo e($td); ?>;white-space:nowrap"><?php echo e($day($p->arrive_at)); ?></td>
                        <td style="<?php echo e($td); ?>"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = ($p->orders ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $no => $q): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><span style="display:inline-block;background:#f1f5f9;border-radius:6px;padding:1px 7px;margin:0 4px 3px 0"><b><?php echo e($no); ?></b><span style="color:#475569"> <?php echo e($n($q)); ?></span></span><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></td>
                        <td style="<?php echo e($td); ?>;text-align:right"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($canAct): ?><button type="button" wire:click="adopt(<?php echo e($p->id); ?>)" style="<?php echo e($btn); ?>">発注して、入荷の予定にする</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></td>
                    </tr>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
            </table></div>
            <p style="font-size:12.5px;color:#64748b;margin-top:6px">計画は、この案のとおりに材料が入るものとして組んであります。発注したら「入荷の予定にする」を押してください。次の組み直しから、発注済みとして数えます。</p>
        <?php elseif($engine === 'frepple' && $planRun?->engine === 'frepple'): ?>
            <p style="font-size:13.5px;color:#0f766e">いまの計画では、発注が要る材料はありません。</p>
        <?php else: ?>
            <p style="font-size:13.5px;color:#475569">内蔵のエンジンは、材料を見ずに計画します。足りるかどうかは、上の表の過不足で確かめてください。<br>計画のエンジンを frePPLe にすると、材料が入る日に合わせて工程を置き、足りない分を「いつまでに・いくつ発注するか」の案にして、ここに出します。</p>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
    </div>

    <div style="<?php echo e($box); ?>">
        <div style="font-weight:700;margin-bottom:6px">入荷の予定（発注済み）</div>
        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($arrivals->isNotEmpty()): ?>
            <div style="overflow-x:auto"><table style="width:100%;min-width:640px;border-collapse:collapse;font-size:13.5px">
                <tr style="background:#f8fafc;color:#475569"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = ['入る日', '材料', '数', 'メモ', '']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><th style="<?php echo e($th); ?>;<?php echo e($i === 2 ? 'text-align:right' : ''); ?>"><?php echo e($c); ?></th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></tr>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $arrivals; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $a): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                    <?php $over = $a->due_date->lt(now()->startOfDay()); ?>
                    <tr>
                        <td style="<?php echo e($td); ?>;white-space:nowrap;<?php echo e($over ? 'color:#b45309;font-weight:700' : ''); ?>"><?php echo e($day($a->due_date)); ?><?php echo e($over ? '・予定の日を過ぎた' : ''); ?></td>
                        <td style="<?php echo e($td); ?>"><b><?php echo e($a->material->code); ?></b> <?php echo e($a->material->name); ?></td>
                        <td style="<?php echo e($td); ?>;text-align:right;white-space:nowrap"><?php echo e($n($a->quantity)); ?> <?php echo e($a->material->unit); ?></td>
                        <td style="<?php echo e($td); ?>;color:#475569"><?php echo e($a->note); ?></td>
                        <td style="<?php echo e($td); ?>;text-align:right"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($canAct): ?><button type="button" wire:click="receive(<?php echo e($a->id); ?>)" wire:confirm="受け入れて、在庫に足しますか" style="<?php echo e($btn); ?>">受け入れる</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></td>
                    </tr>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
            </table></div>
        <?php else: ?>
            <p style="font-size:13.5px;color:#64748b">入荷の予定はありません。</p>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
    </div>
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
<?php /**PATH /app/resources/views/filament/pages/procurement.blade.php ENDPATH**/ ?>