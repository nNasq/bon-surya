<section class="pg-head">
  <div>
    <small class="eyebrow">QR MEJA</small>
    <h1>QR Meja</h1>
    <p>Setiap meja punya <b>kode unik</b> yang diubah menjadi QR. Pelanggan scan QR di meja untuk membuka menu dan memesan; kode yang tercetak di bawah QR dipakai bila kamera bermasalah dan oleh pelayan untuk menandai meja kosong.</p>
  </div>
  <div class="qr-tools">
    <label for="qrBase">Alamat situs untuk pelanggan</label>
    <div class="qr-tools__row">
      <input id="qrBase" class="fld" type="url" inputmode="url" placeholder="https://kafe-anda.com" autocomplete="off" spellcheck="false">
      <button class="btn-white" id="qrAll" type="button"><i data-ico="printer"></i> Cetak Semua</button>
    </div>
    <small id="qrBaseHint">Isi dengan alamat yang bisa dibuka dari HP pelanggan (bukan localhost). Tersimpan di browser ini.</small>
  </div>
</section>

<section class="qr-grid" id="qrGrid" aria-label="Daftar QR meja">
<?php foreach ($meja as $t): ?>
  <article class="qr-card" data-no="<?= e($t['no']) ?>" data-kode="<?= e($t['kode']) ?>" data-url="<?= e($t['url']) ?>">
    <div class="qr-img" role="img" aria-label="QR meja <?= e($t['no']) ?>"></div>
    <h2>Meja <?= e($t['no']) ?></h2>
    <p class="qr-area"><?= e($t['area']) ?> · <?= (int) $t['kursi'] ?> kursi</p>
    <p class="qr-kode"><?= e($t['kode']) ?></p>
    <p class="qr-cta">Scan untuk memesan</p>
    <div class="qr-act">
      <button class="btn-white" type="button" data-act="print"><i data-ico="printer"></i> Cetak</button>
      <button class="btn-white" type="button" data-act="png"><i data-ico="download"></i> PNG</button>
    </div>
  </article>
<?php endforeach; ?>
</section>
<?php if (!$meja): ?><p class="dm-none">Belum ada meja.</p><?php endif; ?>
