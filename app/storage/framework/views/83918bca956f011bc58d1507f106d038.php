
<?php $p = config('kfactorydesk.auth'); ?>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(session('kfactorydesk_oidc_error')): ?>
    <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:8px;padding:8px 12px;font-size:13.5px"><?php echo e(session('kfactorydesk_oidc_error')); ?></div>
<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(in_array($p, ['google', 'microsoft'], true)): ?>
    <a href="<?php echo e(route('oidc.redirect')); ?>" style="display:block;text-align:center;background:#0a9a8f;color:#fff;border-radius:10px;padding:11px;font-weight:700;text-decoration:none">
        <?php echo e($p === 'google' ? 'Google Workspace のアカウントで入る' : 'Microsoft 365 のアカウントで入る'); ?>

    </a>
<?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
<?php /**PATH /app/resources/views/filament/brand/oidc-login.blade.php ENDPATH**/ ?>