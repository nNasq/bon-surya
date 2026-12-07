<?php $badge = $badge ?? ''; ?>
<header class="topbar">
  <div class="brand-logo"><?= e(APP_NAME) ?></div>
  <div class="brand-info"><p><?= e(APP_ADDRESS) ?></p></div>
  <?php if ($badge !== ''): ?><span class="table-badge"><i data-ico="table"></i><?= e($badge) ?></span><?php endif; ?>
</header>
