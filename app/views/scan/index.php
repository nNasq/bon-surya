<main class="app">
  <div class="empty">
    <i data-ico="qr"></i>
    <h2><?= $salah ? 'Kode meja tidak dikenali' : 'Scan QR di meja Anda' ?></h2>
    <p><?= e($pesan ?? ($salah
        ? 'Kode QR ini tidak terdaftar. Scan ulang QR yang ada di meja atau panggil pelayan.'
        : 'Untuk memesan, scan QR code yang ada di meja. Nomor meja terisi otomatis dan Anda tidak perlu membuat akun.')) ?></p>
  </div>

  <form class="scan-kode" method="get" action="<?= e(url('scan/kode')) ?>" autocomplete="off">
    <label for="kodeMeja">Kamera bermasalah? Masukkan kode meja</label>
    <div class="scan-kode__row">
      <input id="kodeMeja" name="kode" type="text" inputmode="text" autocapitalize="characters" spellcheck="false"
             maxlength="12" placeholder="ABCD-EFGH" required pattern="[A-Za-z0-9 \-]{6,12}" aria-describedby="kodeHint">
      <button type="submit">Masuk</button>
    </div>
    <small id="kodeHint">Kode 8 karakter tercetak di bawah QR pada meja.</small>
  </form>

  <?php if ($meja): ?>
    <div class="section-head"><h2>Mode pengembangan: QR meja</h2></div>
    <?php $areaIni = null; foreach ($meja as [$no, $area, $link, $kode]): ?>
      <?php if ($area !== $areaIni): $areaIni = $area; ?>
        <h3 class="scan-area"><?= e($area !== '' ? $area : 'Lainnya') ?></h3>
      <?php endif; ?>
      <a class="app-card role-link" href="<?= e($link) ?>"><b>Meja <?= e($no) ?> · <?= e($kode) ?></b><small><?= e($area) ?> — buka sebagai hasil scan QR</small></a>
    <?php endforeach; ?>
  <?php endif; ?>
</main>
<style>
  .scan-kode { margin: 8px 16px 24px; padding: 18px; border-radius: 18px; background: var(--fill, #fdf1ea); }
  .scan-kode label { display: block; font-weight: 700; margin-bottom: 10px; }
  .scan-kode__row { display: flex; gap: 10px; }
  .scan-kode input { flex: 1; min-width: 0; height: 50px; border-radius: 14px; border: 2px solid #e6cbbd; background: #fff; padding: 0 14px;
                     font-size: 20px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; text-align: center; }
  .scan-kode input:focus { outline: 0; border-color: #c84a00; }
  .scan-kode button { height: 50px; padding: 0 22px; border-radius: 14px; background: #c84a00; color: #fff; font-weight: 700; font-size: 16px; }
  .scan-area { margin: 18px 16px 8px; font-size: 14px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #7a6a63; }
  .scan-kode small { display: block; margin-top: 8px; color: #7a6a63; }
</style>