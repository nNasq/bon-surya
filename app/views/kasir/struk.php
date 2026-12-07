<?php /* Struk checker kasir — ringkas, lebar 80 mm. Variabel: $s (data struk), $cetak (bool). */ ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Struk <?= e($s['kode']) ?></title>
  <link rel="stylesheet" href="<?= e(asset('css/pages/kasir-struk.css')) ?>">
</head>
<body>
<main class="ck">
  <header class="ck-h">
    <b><?= e(APP_NAME) ?></b>
    <span><?= e(APP_ADDRESS) ?></span>
  </header>

  <p class="ck-title">CHECKER</p>

  <dl class="ck-meta">
    <div><dt>Kode</dt><dd>#<?= e($s['kode']) ?></dd></div>
    <div><dt>Meja</dt><dd><?= e($s['meja']) ?> · <?= e($s['tipe']) ?></dd></div>
    <div><dt>Waktu</dt><dd><?= e(date('d/m/Y H:i', $s['waktu'])) ?></dd></div>
    <div><dt>Kasir</dt><dd><?= e($s['kasir']) ?></dd></div>
  </dl>

  <ul class="ck-items">
<?php foreach ($s['items'] as $it): ?>
    <li><b><?= (int) $it['qty'] ?>x</b><span><?= e($it['nama']) ?><?php if ($it['note'] !== ''): ?><small><?= e($it['note']) ?></small><?php endif; ?></span></li>
<?php endforeach; ?>
  </ul>

  <div class="ck-pay">
    <p><span>Total</span><b><?= e(rp($s['total'])) ?></b></p>
    <p><span>Bayar via</span><b><?= e($s['kategori']) ?></b></p>
<?php if (!$s['lunas'] || $s['bagian'] > 1): ?>
    <p><span>Dibayar<?= $s['lunas'] && $s['bagian'] > 1 ? ' (bagian ' . (int) $s['bagian'] . ')' : '' ?></span><b><?= e(rp($s['nominal'])) ?></b></p>
<?php endif; ?>
<?php if ($s['tunai']): ?>
    <p><span>Tunai diterima</span><b><?= e(rp($s['diterima'])) ?></b></p>
    <p><span>Kembali</span><b><?= e(rp($s['kembali'])) ?></b></p>
<?php endif; ?>
<?php if (!$s['lunas']): ?>
    <p><span>Sisa tagihan</span><b><?= e(rp($s['sisa'])) ?></b></p>
<?php endif; ?>
  </div>

  <p class="ck-stamp <?= $s['lunas'] ? 'is-lunas' : '' ?>"><?= $s['lunas'] ? 'LUNAS' : 'BELUM LUNAS' ?></p>

  <button class="ck-btn" onclick="window.print()">Cetak</button>
</main>
<?php if ($cetak): ?>
<script>window.addEventListener('load', function () { setTimeout(function () { window.focus(); window.print(); }, 150); });</script>
<?php endif; ?>
</body>
</html>
