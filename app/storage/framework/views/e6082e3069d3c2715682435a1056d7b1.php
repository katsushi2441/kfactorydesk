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
        $n = max(1, count($dayList));
        $color = function ($b) {
            if ($b['status'] === 'done') return ['#e2e8f0', '#475569'];
            if ($b['late']) return ['#fecaca', '#7f1d1d'];
            if ($b['status'] === 'started') return ['#bfdbfe', '#1e3a8a'];
            return ['#99f6e4', '#134e4a'];
        };
    ?>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <button type="button" wire:click="shift(-7)" style="<?php echo e($btn); ?>">← 前の週</button>
        <button type="button" wire:click="today" style="<?php echo e($btn); ?>">今日から</button>
        <button type="button" wire:click="shift(7)" style="<?php echo e($btn); ?>">次の週 →</button>
        <input type="date" wire:model.live="from" style="<?php echo e($btn); ?>">
        <input type="text" wire:model.live.debounce.500ms="order" placeholder="受注番号で目立たせる" style="<?php echo e($btn); ?>;width:190px">
        <span style="margin-left:auto;font-size:13px;color:#64748b">稼働 <?php echo e($hours); ?>・いつもの計画のエンジン: <b><?php echo e(\App\Models\PlanRun::ENGINES[$engine]); ?></b></span>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:12px;font-size:12.5px;color:#475569">
        <span><i style="display:inline-block;width:14px;height:10px;background:#99f6e4;border-radius:3px"></i> まだ</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#bfdbfe;border-radius:3px"></i> 着手</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#e2e8f0;border-radius:3px"></i> 完了</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:#fecaca;border-radius:3px"></i> 期限に遅れる受注</span>
        <span><i style="display:inline-block;width:14px;height:10px;border:2px solid #0f766e;border-radius:3px"></i> 確定（動かさない）</span>
        <span><i style="display:inline-block;width:14px;height:10px;border-bottom:3px solid #f59e0b"></i> 直近の組み直しで動いた</span>
        <span><i style="display:inline-block;width:14px;height:10px;background:repeating-linear-gradient(45deg,#cbd5e1,#cbd5e1 3px,#f1f5f9 3px,#f1f5f9 6px)"></i> 機械を止める時間</span>
    </div>

    <div style="overflow-x:auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px">
        <div style="min-width:980px">
            <div style="display:flex;border-bottom:2px solid #e2e8f0;background:#f8fafc;font-size:13px;color:#475569">
                <div style="width:150px;flex:none;padding:7px 10px;font-weight:700">機械</div>
                <div style="flex:1;display:flex">
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $dayList; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $d): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                        <div style="flex:1;padding:7px 4px;text-align:center;border-left:1px solid #e2e8f0;<?php echo e($d->isToday() ? 'background:#ecfeff;font-weight:700;color:#0f766e' : ''); ?>"><?php echo e($d->format('n/j')); ?>（<?php echo e($dows[$d->dayOfWeek]); ?>）</div>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                </div>
            </div>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $rows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                <div style="display:flex;border-bottom:1px solid #eef2f7">
                    <div style="width:150px;flex:none;padding:10px;font-size:13.5px"><b><?php echo e($row['machine']->name); ?></b><div style="font-size:11.5px;color:#94a3b8"><?php echo e($row['machine']->code); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($row['machine']->kind === 'outside'): ?>・外注<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></div></div>
                    <div style="flex:1;position:relative;height:54px;background-image:linear-gradient(to right,#e2e8f0 1px,transparent 1px);background-size:<?php echo e(100 / $n); ?>% 100%">
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $row['stops']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $st): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                            <div title="<?php echo e($st['tip']); ?>" style="position:absolute;top:0;bottom:0;left:<?php echo e($st['left']); ?>%;width:<?php echo e($st['width']); ?>%;background:repeating-linear-gradient(45deg,#cbd5e1,#cbd5e1 4px,#f1f5f9 4px,#f1f5f9 8px);opacity:.85">
                                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($canPlan): ?><button type="button" wire:click="removeStop(<?php echo e($st['id']); ?>)" wire:confirm="この止める時間を消しますか" title="消す" style="position:absolute;top:1px;right:2px;font-size:11px;color:#475569;background:#fff;border-radius:4px;padding:0 4px">×</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                            </div>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($nowPos !== null): ?><div style="position:absolute;top:0;bottom:0;left:<?php echo e($nowPos); ?>%;width:2px;background:#ef4444;z-index:3" title="いま"></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $row['bars']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $b): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                            <?php [$bg, $fg] = $color($b); $sel = $picked === $b['id']; ?>
                            <button type="button" wire:click="pick(<?php echo e($b['id']); ?>)" title="<?php echo e($b['tip']); ?>"
                                style="position:absolute;top:<?php echo e($row['machine']->kind === 'outside' ? 6 + ($i % 3) * 15 : 9); ?>px;height:<?php echo e($row['machine']->kind === 'outside' ? 13 : 36); ?>px;left:<?php echo e($b['left']); ?>%;width:<?php echo e($b['width']); ?>%;background:<?php echo e($bg); ?>;color:<?php echo e($fg); ?>;border-radius:5px;overflow:hidden;white-space:nowrap;font-size:11px;line-height:1.25;text-align:left;padding:1px 4px;z-index:2;
                                border:<?php echo e($b['locked'] ? '2px solid #0f766e' : '1px solid rgba(15,23,42,.18)'); ?>;<?php echo e($b['moved'] ? 'border-bottom:3px solid #f59e0b;' : ''); ?><?php echo e($sel || $b['hl'] ? 'outline:3px solid #f97316;outline-offset:1px;z-index:4;' : ''); ?>">
                                <b><?php echo e(substr($b['no'], -4)); ?></b> <?php echo e($b['name']); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($row['machine']->kind !== 'outside'): ?><br><?php echo e($b['item']); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                            </button>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                    </div>
                </div>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
        </div>
    </div>

    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($pickedStep): ?>
        <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:12px 16px;display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;font-size:14px">
            <div><b><?php echo e($pickedStep->order->no); ?></b> <?php echo e($pickedStep->order->item_name); ?>（<?php echo e($pickedStep->order->customer?->name); ?>）</div>
            <div>工程 <b><?php echo e($pickedStep->name); ?></b>・<?php echo e($pickedStep->resource?->name); ?>・<?php echo e($pickedStep->minutes()); ?> 分</div>
            <div>計画 <?php echo e($pickedStep->plan_start?->format('n/j H:i')); ?>〜<?php echo e($pickedStep->plan_end?->format('n/j H:i')); ?></div>
            <div>期限 <?php echo e($pickedStep->order->deadline()->format('n/j H:i')); ?></div>
            <div><?php echo e($pickedStep->statusLabel()); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($pickedStep->locked): ?>・確定<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></div>
            <div style="margin-left:auto;display:flex;gap:8px">
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($canPlan && $pickedStep->status === 'todo'): ?>
                    <button type="button" wire:click="toggleLock" style="<?php echo e($btn); ?>;border-color:#0f766e;color:#0f766e;font-weight:700"><?php echo e($pickedStep->locked ? '確定を外す' : '確定にする（動かさない）'); ?></button>
                <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <a href="<?php echo e(url('/admin/orders/'.$pickedStep->order_id.'/edit')); ?>" style="<?php echo e($btn); ?>">受注を開く</a>
            </div>
        </div>
    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($late->isNotEmpty()): ?>
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:12px 16px;font-size:14px;color:#7f1d1d">
            <b>このままだと期限に遅れる受注 <?php echo e($late->count()); ?> 件</b>
            <ul style="margin:6px 0 0;padding-left:18px">
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $late; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $o): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                    <li><a href="<?php echo e(url('/admin/plan-board?order='.$o->no)); ?>" style="text-decoration:underline"><?php echo e($o->no); ?></a> <?php echo e($o->item_name); ?>（<?php echo e($o->customer?->name); ?>）: 計画の終わり <?php echo e($o->planEnd()?->format('n/j H:i')); ?>・期限 <?php echo e($o->deadline()->format('n/j H:i')); ?></li>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
            </ul>
        </div>
    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px 16px">
        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(! $planRun): ?>
            <div style="color:#64748b;font-size:14px">まだ組み直していません。右上の「組み直す」で計画を作ります。</div>
        <?php else: ?>
            <div style="font-size:14px;margin-bottom:8px"><b><?php echo e($planRun->at->format('n/j H:i')); ?> の組み直し</b>（<?php echo e($planRun->engineLabel()); ?>・<?php echo e($planRun->user_name ?? '—'); ?>）<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($planRun->reason): ?>・理由: <?php echo e($planRun->reason); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                ・工程 <?php echo e($planRun->steps_total); ?> 件のうち <b>動いた <?php echo e($planRun->steps_moved); ?> 件</b>・遅れる受注 <?php echo e($planRun->orders_late); ?> 件<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($planRun->mode): ?>・<?php echo e(\App\Models\PlanRun::MODES[$planRun->mode] ?? $planRun->mode); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($planRun->setup_minutes !== null && $planRun->setup_minutes_full): ?>・段取りの合計 <?php echo e(number_format($planRun->setup_minutes)); ?> 分<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($planRun->setup_minutes < $planRun->setup_minutes_full): ?>（同じ組を続けて <?php echo e(number_format($planRun->setup_minutes_full - $planRun->setup_minutes)); ?> 分 減った）<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?> <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($planRun->message): ?><div style="font-size:12.5px;color:#b45309"><?php echo e($planRun->message); ?></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <a href="<?php echo e(url('/admin/plan-runs')); ?>" style="margin-left:8px;color:#0a9a8f;text-decoration:underline">前の組み直しを見る</a></div>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($changes->isEmpty()): ?>
                <div style="color:#64748b;font-size:14px">動いた工程はありません。</div>
            <?php else: ?>
                <div style="overflow-x:auto">
                    <table style="width:100%;min-width:760px;border-collapse:collapse;font-size:13.5px">
                        <tr style="background:#f8fafc;color:#475569;text-align:left">
                            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = ['機械', '受注番号', '品名', '工程', '前', '後', 'ずれ']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $h): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><th style="padding:7px;border-bottom:2px solid #e2e8f0;white-space:nowrap"><?php echo e($h); ?></th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                        </tr>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $changes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                            <?php $sh = $c->shiftMinutes(); ?>
                            <tr wire:click="pick(<?php echo e($c->order_step_id); ?>)" style="cursor:pointer;<?php echo e($picked === $c->order_step_id ? 'background:#fff7ed' : ''); ?>">
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap"><?php echo e($c->step?->resource?->name); ?></td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;font-weight:700"><?php echo e($c->step?->order?->no); ?></td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7"><?php echo e($c->step?->order?->item_name); ?></td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap"><?php echo e($c->step?->name); ?></td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap;color:#64748b"><?php echo e($c->before_start ? $c->before_start->format('n/j H:i').'〜'.$c->before_end?->format('H:i') : '（計画なし）'); ?></td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap"><?php echo e($c->after_start?->format('n/j H:i')); ?>〜<?php echo e($c->after_end?->format('n/j H:i')); ?></td>
                                <td style="padding:6px 7px;border-bottom:1px solid #eef2f7;white-space:nowrap;font-weight:700;color:<?php echo e($sh === null ? '#64748b' : ($sh > 0 ? '#b45309' : '#0f766e')); ?>">
                                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($sh === null): ?> 新しく入った <?php elseif($sh === 0): ?> 終わりだけ変わった <?php else: ?> <?php echo e($sh > 0 ? '後ろへ' : '前へ'); ?> <?php echo e(abs($sh) >= 60 ? intdiv(abs($sh), 60).' 時間 ' : ''); ?><?php echo e(abs($sh) % 60); ?> 分<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                                </td>
                            </tr>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                    </table>
                </div>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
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
<?php /**PATH /app/resources/views/filament/pages/plan-board.blade.php ENDPATH**/ ?>