<?php
$tgl = fn(?int $t): string => $t ? date('d/m/Y H:i', $t) . ' WIB' : '-';
?>
  <main class="app">
    <?php partial('templates/customer_top'); ?>

    <article class="struk app-card" id="struk">
      <header class="struk-h">
        <h1><?= e(APP_NAME) ?></h1>
        <p><?= e(APP_ADDRESS) ?></p>
        <span class="struk-lunas">LUNAS</span>
      </header>

      <dl class="struk-meta">
        <div><dt>No. Pesanan</dt><dd>#<?= e($s['kode']) ?></dd></div>
        <div><dt>Meja</dt><dd><?= e($s['meja']) ?></dd></div>
        <div><dt>Waktu pesan</dt><dd><?= e($tgl($s['dibuat'])) ?></dd></div>
        <div><dt>Waktu bayar</dt><dd><?= e($tgl($s['lunasPada'])) ?></dd></div>
        <?php if ($s['kasir'] !== ''): ?><div><dt>Kasir</dt><dd><?= e($s['kasir']) ?></dd></div><?php endif; ?>
      </dl>

      <ul class="struk-items">
        <?php foreach ($s['lines'] as $l): ?>
          <li>
            <div>
              <b><?= (int) $l['qty'] ?>× <?= e($l['nama']) ?></b>
              <?php if ($l['opsi'] !== '' || $l['note'] !== ''): ?>
                <small><?= e(trim($l['opsi'] . ($l['opsi'] !== '' && $l['note'] !== '' ? ' • ' : '') . $l['note'])) ?></small>
              <?php endif; ?>
              <small><?= (int) $l['qty'] ?> × <?= rp($l['unit']) ?></small>
            </div>
            <span><?= rp($l['unit'] * $l['qty']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>

      <div class="struk-sum">
        <div><span>Subtotal</span><span><?= rp($s['subtotal']) ?></span></div>
        <?php if ($s['diskon'] > 0): ?><div><span>Diskon<?= $s['voucher'] !== '' ? ' (Voucher ' . e($s['voucher']) . ')' : '' ?></span><span>− <?= rp($s['diskon']) ?></span></div><?php endif; ?>
        <div><span>PB1 Restoran (<?= (int) round(PAJAK_SERVIS * 100) ?>%)</span><span><?= rp($s['pajak']) ?></span></div>
        <?php $bulat = $s['total'] - ($s['subtotal'] - $s['diskon'] + $s['pajak']); if ($bulat !== 0): ?><div><span>Pembulatan</span><span><?= e(rp_selisih($bulat)) ?></span></div><?php endif; ?>
        <div class="struk-total"><span>Total</span><span><?= rp($s['total']) ?></span></div>
      </div>

      <div class="struk-sum struk-pay">
        <?php foreach ($s['pembayaran'] as $p): ?>
          <div><span>Dibayar (<?= e($p['via']) ?>)</span><span><?= rp($p['nominal']) ?></span></div>
          <?php if ($p['kembali'] > 0): ?>
            <div><span>Uang diterima</span><span><?= rp($p['diterima']) ?></span></div>
            <div><span>Kembalian</span><span><?= rp($p['kembali']) ?></span></div>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <?php $adaWifi = WIFI_NAMA !== '' && WIFI_PASSWORD !== ''; $adaLink = LINK_KRITIK_SARAN !== ''; ?>
      <?php if ($adaWifi || $adaLink): ?>
        <dl class="struk-info">
          <?php if ($adaWifi): ?>
            <div><dt>WiFi</dt><dd><?= e(WIFI_NAMA) ?></dd></div>
            <div><dt>Password</dt><dd><span id="wifiPass"><?= e(WIFI_PASSWORD) ?></span><button type="button" class="struk-copy" id="btnWifi" data-copy="<?= e(WIFI_PASSWORD) ?>" aria-label="Salin password WiFi">Salin</button></dd></div>
          <?php endif; ?>
          <?php if ($adaLink): ?>
            <div><dt>Kritik &amp; saran</dt><dd><a href="<?= e(LINK_KRITIK_SARAN) ?>" target="_blank" rel="noopener noreferrer"><?= e(preg_replace('#^https?://(www\.)?#', '', rtrim(LINK_KRITIK_SARAN, '/'))) ?></a></dd></div>
          <?php endif; ?>
        </dl>
      <?php endif; ?>

      <p class="struk-foot">Terima Kasih Atas Kunjungan Anda<br>*** <?= e(APP_NAME) ?> ***</p>
    </article>

    <div class="st-actions struk-actions">
      <a class="app-btn app-btn--soft" href="<?= e(url('status')) ?>">Kembali</a>
      <button class="app-btn app-btn--accent" id="btnCetak"><i data-ico="receipt"></i> Cetak / Simpan PDF</button>
    </div>
  </main>
  <?php partial('templates/bottom_nav', ['active' => $active]); ?>
