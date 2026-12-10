<?php
$u = $user;
$warnStok = $warnStok ?? 0;
$nav = [
    ['laporan', 'Laporan & Riwayat Periode', 'owner/report'],
    ['persediaan', 'Manajemen Persediaan', 'owner/persediaan'],
    ['varian', 'Varian & Add-ons', 'owner/varian'],
    ['monitoring', 'Monitoring Persediaan', 'owner/monitoring'],
    ['qris', 'Tracking Pembayaran QRIS', 'owner/qris'],
    ['akses', 'Hak Akses & Kendali Sistem', 'owner/access'],
];
?>
<div class="ow-shell">
  <aside class="ow-side">
    <div class="ow-brand">
      <span class="ow-logo">S</span>
      <div><b>BON SURYA</b><small>SUPERVISOR ACCESS</small></div>
    </div>
    <nav class="ow-nav" aria-label="Menu owner">
      <?php foreach ($nav as [$k, $label, $route]): ?>
        <a href="<?= e(url($route)) ?>" class="<?= $active === $k ? 'is-active' : '' ?>"<?= $active === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if (in_array($k, ['persediaan', 'monitoring'], true) && $warnStok > 0): ?><em class="ow-badge" title="Menu stok menipis / habis"><?= (int) $warnStok ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
  </aside>

  <div class="ow-main">
    <header class="ow-top">
      <p><b><?= e($u['nama']) ?></b><small><?= e($u['peran']) ?></small></p>
      <span class="ow-avatar" aria-hidden="true"><?= e($u['inisial']) ?></span>
      <?php partial('templates/logout', ['cls' => 'ow-out']); ?>
    </header>
    <main class="ow-body">
