<?php if (defined('VAZIN_ADMIN_FOOT_RENDERED')) return; define('VAZIN_ADMIN_FOOT_RENDERED',true); ?>
</main>
<?php if ($currentUser): ?>
    <footer class="cms-workspace-footer"><span>VazinCMS · مدیریت محتوا</span><span>نسخه <bdi dir="ltr"><?= VazinCMS\Security::e((string)$appVersion) ?></bdi></span></footer>
  </div>
</div>
<?php else: ?>
<footer><?= VazinCMS\Security::e($customerBrand ?? VazinCMS\SiteBrand::name()) ?> · مدیریت سایت</footer>
<?php endif; ?>
<script src="/assets/security-1061.js?v=<?=rawurlencode($appVersion)?>" defer></script>
<script src="/assets/app-14.js?v=<?=rawurlencode($appVersion)?>" defer></script>
<script src="/assets/admin-53.js?v=5.3.0" defer></script>
<script src="/assets/admin-60.js?v=6.0.0" defer></script>
<script src="/assets/theme-70.js?v=<?=rawurlencode($appVersion)?>" defer></script>
<?php if ($currentUser): ?><script src="/assets/admin-workspace-v1.js?v=<?=rawurlencode($appVersion)?>" defer></script><?php endif; ?>
</body></html>
