<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>看板・ラベル <?php echo e($o->no); ?></title>
<style>
    body{font-family:"Noto Sans JP","Hiragino Sans","Yu Gothic",sans-serif;margin:0;background:#f1f5f9;color:#0f172a}
    .bar{background:#fff;border-bottom:1px solid #e2e8f0;padding:10px 16px;display:flex;gap:12px;align-items:center;position:sticky;top:0}
    .bar button,.bar a{border:1px solid #cbd5e1;border-radius:8px;padding:7px 14px;background:#fff;font-size:14px;color:#0f172a;text-decoration:none;cursor:pointer}
    .bar .p{background:#0a9a8f;color:#fff;border-color:#0a9a8f;font-weight:700}
    h2{font-size:15px;margin:18px 16px 8px;color:#475569}
    .sheet{display:flex;flex-wrap:wrap;gap:10px;padding:0 16px 8px}
    .card{background:#fff;border:1.5px solid #0f172a;border-radius:6px;width:92mm;padding:4mm;box-sizing:border-box;page-break-inside:avoid}
    .kind{display:inline-block;font-size:11px;font-weight:800;border:1px solid #0f172a;border-radius:4px;padding:1px 6px}
    .no{font-size:20px;font-weight:800;letter-spacing:.03em;margin:3px 0 1px}
    .big{font-size:17px;font-weight:800}
    .row{font-size:12.5px;display:flex;gap:8px;margin-top:2px}.row b{min-width:5.5em;color:#475569;font-weight:600}
    .bc{margin-top:5px;text-align:center}.bc svg{max-width:100%;height:auto}.bc div{font-family:ui-monospace,monospace;font-size:13px;letter-spacing:.12em}
    @media print{body{background:#fff}.bar,h2{display:none}.sheet{padding:0;gap:4mm}}
</style>
</head>
<body>
<div class="bar"><button class="p" onclick="window.print()">印刷する</button><a href="<?php echo e(url('/admin/orders/'.$o->id.'/edit')); ?>">受注に戻る</a>
    <span style="font-size:13px;color:#64748b">バーコードは CODE39。看板＝受注番号＋工程の番号2桁、製品ラベル＝受注番号＋箱番2桁</span></div>

<h2>看板（工程ごと。現場で読んで、着手・完了を入れる）</h2>
<div class="sheet">
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $o->steps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
    <div class="card">
        <span class="kind">看板</span>
        <div class="no"><?php echo e($o->no); ?> <span style="font-size:14px;font-weight:600">工程 <?php echo e($s->seq); ?></span></div>
        <div class="big"><?php echo e($s->name); ?>　<span style="font-size:13px;font-weight:600"><?php echo e($s->resource?->name); ?></span></div>
        <div class="row"><b>品名</b><span><?php echo e($o->item_name); ?></span></div>
        <div class="row"><b>得意先</b><span><?php echo e($o->customer?->name ?? '—'); ?></span></div>
        <div class="row"><b>数量</b><span><?php echo e(number_format($o->quantity)); ?> <?php echo e($o->unit); ?></span></div>
        <div class="row"><b>計画</b><span><?php echo e($s->plan_start ? $s->plan_start->format('n/j H:i').'〜'.$s->plan_end->format('n/j H:i') : '—'); ?></span></div>
        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($s->pickup_date): ?><div class="row"><b>外注の引取</b><span><?php echo e($s->pickup_date->format('n/j')); ?></span></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        <div class="row"><b>出荷予定</b><span><?php echo e($o->ship_date?->format('n/j') ?? '—'); ?>　<?php echo e($o->carrier); ?></span></div>
        <div class="bc"><?php echo \App\Support\Code39::svg($s->kanbanCode()); ?><div><?php echo e($s->kanbanCode()); ?></div></div>
    </div>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
</div>

<h2>製品ラベル（箱ごと。棚に入れるとき・積み込むときに読む）</h2>
<div class="sheet">
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $boxes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $b): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
    <div class="card">
        <span class="kind">製品</span>
        <div class="no"><?php echo e($o->no); ?> <span style="font-size:14px;font-weight:600">箱 <?php echo e($b['no']); ?> / <?php echo e(count($boxes)); ?></span></div>
        <div class="big"><?php echo e($o->item_name); ?></div>
        <div class="row"><b>得意先</b><span><?php echo e($o->customer?->name ?? '—'); ?></span></div>
        <div class="row"><b>納品先</b><span><?php echo e($o->customer?->ship_to ?? '—'); ?></span></div>
        <div class="row"><b>入数</b><span><?php echo e(number_format($b['qty'])); ?> <?php echo e($o->unit); ?></span></div>
        <div class="row"><b>出荷予定</b><span><?php echo e($o->ship_date?->format('n/j') ?? '—'); ?>　<?php echo e($o->carrier); ?></span></div>
        <div class="bc"><?php echo \App\Support\Code39::svg($b['label']); ?><div><?php echo e($b['label']); ?></div></div>
    </div>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
</div>

<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($wip->isNotEmpty()): ?>
<h2>中間品のラベル</h2>
<div class="sheet">
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $wip; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
    <div class="card">
        <span class="kind">中間品</span>
        <div class="no"><?php echo e($o->no); ?></div>
        <div class="big"><?php echo e($o->item_name); ?></div>
        <div class="row"><b>数量</b><span><?php echo e(number_format((int) $p->quantity)); ?> <?php echo e($o->unit); ?></span></div>
        <div class="bc"><?php echo \App\Support\Code39::svg($p->label); ?><div><?php echo e($p->label); ?></div></div>
    </div>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
</div>
<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
</body>
</html>
<?php /**PATH /app/resources/views/labels/order.blade.php ENDPATH**/ ?>