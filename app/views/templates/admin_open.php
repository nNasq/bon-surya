<?php

$u = $user;
$nav = [
    ['menu', 'Data Menu', 'book', 'admin'],
    ['analisis', 'Analisis Penjualan', 'chart', 'admin/sales'],
    ['promo', 'Promo & Reservasi', 'chair', 'admin/promo'],
    ['voucher', 'Kode Voucher', 'tag', 'admin/voucher'],
    ['banner', 'Banner Promo', 'gift', 'admin/banner'],
    ['loyalty', 'Loyalty Card', 'star', 'admin/loyalty'],
    ['persediaan', 'Persediaan Menu', 'box', 'admin/persediaan'],
    ['varian', 'Varian & Add-ons', 'sliders', 'admin/varian'],
    ['monitoring', 'Monitoring Stok', 'eye', 'admin/monitoring'],
    ['qris', 'Tracking QRIS', 'cash', 'admin/qris'],
    ['qr', 'QR Meja', 'qr', 'admin/qr'],
];
$warnStok = $warnStok ?? 0;

$polos = $active === 'menu';
?>
<div class="adm-shell">
  <aside class="adm-side">
    <div class="adm-brand">
      <span class="adm-logo"><i data-ico="utensils"></i></span>
      <?php if ($polos): ?><div><b>Admin Page</b></div><?php else: ?><div><b>Savor &amp; Dine</b><small>PORTAL ADMIN OPERASIONAL</small></div><?php endif; ?>
    </div>
    <p class="adm-label">MENU OPERASIONAL</p>
    <nav class="adm-nav" aria-label="Menu admin">
      <?php foreach ($nav as [$k, $label, $ic, $route]): ?>
        <a href="<?= e(url($route)) ?>" class="<?= $active === $k ? 'is-active' : '' ?>"<?= $active === $k ? ' aria-current="page"' : '' ?>>
          <i data-ico="<?= $ic ?>"></i><span><?= e($label) ?></span><?php if (in_array($k, ['persediaan', 'monitoring'], true) && $warnStok > 0): ?><em class="adm-badge" title="Menu stok kritis / habis"><?= (int) $warnStok ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="adm-me">
      <p><i class="avatar" data-ico="user"></i><span><b><?= e($u['nama']) ?></b><small><?= e($u['peran']) ?></small></span></p>
      <?php partial('templates/logout', ['cls' => 'adm-out']); ?>
    </div>
  </aside>

  <div class="adm-main">
    <header class="adm-top">
      <span class="adm-brand-mini"><span class="adm-logo"><i data-ico="utensils"></i></span></span>
      <nav class="crumb" aria-label="Breadcrumb"><a href="<?= e(url('admin')) ?>">Admin Page</a><i data-ico="chevron"></i><span><?= e($crumb) ?></span></nav>
      <?php if ($polos): ?><span class="ms-auto"></span><?php else: ?><button class="adm-bell" id="btnBell" aria-label="Notifikasi"><i data-ico="bell"></i><em></em></button><?php endif; ?>
      <i class="avatar" data-ico="user" aria-label="<?= e($u['nama']) ?>"></i>
    </header>
    <main class="adm-body">
