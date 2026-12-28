<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>棚番のラベル</title>
<style>
    body{font-family:"Noto Sans JP","Hiragino Sans","Yu Gothic",sans-serif;margin:0;background:#f1f5f9;color:#0f172a}
    .bar{background:#fff;border-bottom:1px solid #e2e8f0;padding:10px 16px;display:flex;gap:12px;align-items:center}
    .bar button,.bar a{border:1px solid #cbd5e1;border-radius:8px;padding:7px 14px;background:#fff;font-size:14px;color:#0f172a;text-decoration:none;cursor:pointer}
    .bar .p{background:#0a9a8f;color:#fff;border-color:#0a9a8f;font-weight:700}
    .sheet{display:flex;flex-wrap:wrap;gap:10px;padding:16px}
    .card{background:#fff;border:1.5px solid #0f172a;border-radius:6px;width:62mm;padding:4mm;box-sizing:border-box;text-align:center;page-break-inside:avoid}
    .no{font-size:28px;font-weight:800;letter-spacing:.06em}.z{font-size:12px;color:#475569}
    .bc svg{max-width:100%;height:auto}
    @media print{body{background:#fff}.bar{display:none}.sheet{padding:0;gap:4mm}}
</style>
</head>
<body>
<div class="bar"><button class="p" onclick="window.print()">印刷する</button><a href="<?php echo e(url('/admin/racks')); ?>">棚に戻る</a></div>
<div class="sheet">
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $racks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
    <div class="card"><div class="z">棚　<?php echo e($r->zone); ?></div><div class="no"><?php echo e($r->code); ?></div><div class="bc"><?php echo \App\Support\Code39::svg($r->code, 50, 1.8); ?></div></div>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
</div>
</body>
</html>
<?php /**PATH /app/resources/views/labels/racks.blade.php ENDPATH**/ ?>