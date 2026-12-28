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
        $modes = ['ask' => ['調べる', '棚・現物・看板・受注番号を読む'], 'move' => ['棚に入れる・移す', '棚番 → 現物のラベル'], 'step' => ['工程の実績', '看板を読んで 着手・完了'], 'ship' => ['積み込み', '現物のラベルを読む']];
    ?>
    <div style="max-width:720px;display:flex;flex-direction:column;gap:14px">
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:8px">
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $modes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $k => [$t, $d]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                <button type="button" wire:click="setMode('<?php echo e($k); ?>')" style="border-radius:12px;padding:12px 10px;text-align:left;border:2px solid <?php echo e($mode === $k ? '#0a9a8f' : '#e2e8f0'); ?>;background:<?php echo e($mode === $k ? '#ecfdf5' : '#fff'); ?>">
                    <div style="font-weight:800;font-size:16px;color:<?php echo e($mode === $k ? '#0b3b38' : '#334155'); ?>"><?php echo e($t); ?></div>
                    <div style="font-size:12px;color:#64748b"><?php echo e($d); ?></div>
                </button>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
        </div>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'move'): ?>
            <div style="background:#ecfeff;border:1px solid #a5f3fc;border-radius:12px;padding:10px 14px;font-size:15px;display:flex;align-items:center;gap:10px">
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($rack): ?>
                    <div>いまの棚 <b style="font-size:20px"><?php echo e($rack->code); ?></b> <?php echo e($rack->zone); ?></div>
                    <button type="button" wire:click="clearRack" style="margin-left:auto;border:1px solid #cbd5e1;border-radius:8px;padding:4px 10px;background:#fff;font-size:13px">棚を選び直す</button>
                <?php else: ?>
                    <div>まず<b>棚番</b>を読んでください。続けて、その棚に入れる現物のラベルを読みます。</div>
                <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </div>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <form wire:submit="scan" style="display:flex;gap:8px">
            <input id="floor-code" type="text" wire:model="code" autocomplete="off" autocapitalize="characters" inputmode="text" autofocus
                placeholder="バーコードを読む（手で打って Enter でも）"
                style="flex:1;border:2px solid #0a9a8f;border-radius:12px;padding:14px 14px;font-size:20px;font-family:ui-monospace,monospace;letter-spacing:.04em">
            <button type="submit" style="border-radius:12px;padding:0 20px;background:#0a9a8f;color:#fff;font-weight:800;font-size:16px">読む</button>
        </form>
        <div id="floor-cam" style="display:none">
            <button type="button" id="floor-cam-btn" style="border:1px solid #cbd5e1;border-radius:10px;padding:8px 14px;background:#fff;font-size:14px">カメラで読む</button>
            <video id="floor-video" playsinline muted style="display:none;width:100%;max-height:260px;border-radius:12px;background:#000;margin-top:8px"></video>
        </div>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($result): ?>
            <div style="border-radius:14px;padding:14px 16px;border:2px solid <?php echo e($result['kind'] === 'ok' ? '#34d399' : '#f87171'); ?>;background:<?php echo e($result['kind'] === 'ok' ? '#f0fdf4' : '#fef2f2'); ?>">
                <div style="font-weight:800;font-size:18px;color:<?php echo e($result['kind'] === 'ok' ? '#065f46' : '#991b1b'); ?>"><?php echo e($result['title']); ?></div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $result['lines']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $l): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><div style="font-size:15px;margin-top:4px;color:#1f2937"><?php echo e($l); ?></div><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'step' && $step && $result['kind'] === 'ok'): ?>
                    <div style="display:flex;gap:10px;margin-top:12px">
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($step->status === 'todo'): ?><button type="button" wire:click="stepAct('start')" style="flex:1;border-radius:12px;padding:14px;background:#2563eb;color:#fff;font-weight:800;font-size:17px">着手</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($step->status !== 'done'): ?><button type="button" wire:click="stepAct('finish')" style="flex:1;border-radius:12px;padding:14px;background:#0a9a8f;color:#fff;font-weight:800;font-size:17px">完了</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    </div>
                <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </div>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($log): ?>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px 14px">
                <div style="font-size:12.5px;color:#64748b;margin-bottom:4px">この画面で読んだもの（新しい順）</div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $log; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $l): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                    <div style="font-size:13.5px;padding:3px 0;border-top:1px solid #f1f5f9;color:<?php echo e($l['kind'] === 'ok' ? '#1f2937' : '#b91c1c'); ?>"><span style="color:#94a3b8;font-family:ui-monospace,monospace"><?php echo e($l['at']); ?></span> <?php echo e($l['text']); ?></div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
            </div>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moves->isNotEmpty()): ?>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px 14px">
                <div style="font-size:12.5px;color:#64748b;margin-bottom:4px">今日の自分の記録</div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $moves; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                    <div style="font-size:13.5px;padding:3px 0;border-top:1px solid #f1f5f9"><span style="color:#94a3b8;font-family:ui-monospace,monospace"><?php echo e($m->at->format('H:i')); ?></span>
                        <?php echo e($m->package?->label); ?> <?php echo e($m->typeLabel()); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($m->toRack): ?> → 棚 <?php echo e($m->toRack->code); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?> <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($m->type !== 'store' && $m->fromRack): ?>（<?php echo e($m->fromRack->code); ?> から）<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
            </div>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
    </div>

        <?php
        $__scriptKey = '898278795-0';
        ob_start();
    ?>
    <script>
        const input = document.getElementById('floor-code');
        const focus = () => { if (input && document.activeElement !== input && ! document.querySelector('.fi-modal-open')) input.focus({ preventScroll: true }); };
        $wire.on('floor-scanned', ({ kind }) => {
            setTimeout(focus, 50);
            try {   // 読めたときは短い音、だめなときは低い音を2回
                const ac = new (window.AudioContext || window.webkitAudioContext)();
                const beep = (f, t, d) => { const o = ac.createOscillator(), g = ac.createGain(); o.frequency.value = f; o.connect(g); g.connect(ac.destination); g.gain.value = 0.08; o.start(ac.currentTime + t); o.stop(ac.currentTime + t + d); };
                kind === 'ok' ? beep(1200, 0, 0.09) : (beep(300, 0, 0.18), beep(300, 0.25, 0.18));
                if (navigator.vibrate) navigator.vibrate(kind === 'ok' ? 40 : [120, 80, 120]);
            } catch (e) {}
        });
        document.addEventListener('click', (e) => { if (! e.target.closest('button,a,input,video')) focus(); });
        // カメラ: ブラウザがバーコードの読み取り（BarcodeDetector）を持っているときだけ出す
        if ('BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
            const box = document.getElementById('floor-cam'), btn = document.getElementById('floor-cam-btn'), video = document.getElementById('floor-video');
            box.style.display = 'block';
            let stream = null, last = '', lastAt = 0;
            btn.addEventListener('click', async () => {
                if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; video.style.display = 'none'; btn.textContent = 'カメラで読む'; return; }
                try {
                    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                    video.srcObject = stream; video.style.display = 'block'; await video.play(); btn.textContent = 'カメラを止める';
                    const det = new BarcodeDetector({ formats: ['code_39', 'code_128', 'qr_code', 'ean_13'] });
                    const tick = async () => {
                        if (! stream) return;
                        try {
                            const r = await det.detect(video);
                            if (r.length && (r[0].rawValue !== last || Date.now() - lastAt > 2500)) { last = r[0].rawValue; lastAt = Date.now(); $wire.set('code', last, false); $wire.scan(); }
                        } catch (e) {}
                        setTimeout(tick, 250);
                    };
                    tick();
                } catch (e) { alert('カメラを使えませんでした: ' + e.message); stream = null; }
            });
        }
    </script>
        <?php
        $__output = ob_get_clean();

        \Livewire\store($this)->push('scripts', $__output, $__scriptKey)
    ?>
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
<?php /**PATH /app/resources/views/filament/pages/floor-scan.blade.php ENDPATH**/ ?>