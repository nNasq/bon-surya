  <main class="app app--pay app--tunai" data-meja="<?= e($meja) ?>" data-ref="<?= e($ref) ?>" data-cek="<?= e($urlCek) ?>" data-lanjut="<?= e($urlLanjut) ?>">

    <header class="pay-top">
      <a class="back" href="<?= e(url('checkout')) ?>" aria-label="Kembali ke Checkout"><i data-ico="back"></i></a>
      <div class="pay-title"><span>Bayar Tunai</span></div>
      <span class="table-badge"><i data-ico="table"></i><?= e($meja) ?></span>
    </header>

    <div class="tn-layout">

      <div class="tn-col tn-col--main">

        <!-- Tiket pembayaran: ditunjukkan ke kasir -->
        <section class="app-card tn-ticket">
          <div class="tn-hero">
            <span class="tn-hero-ico"><i data-ico="register"></i></span>
            <h1>Selesaikan Pembayaran di Kasir</h1>
            <p>Silakan menuju kasir dan tunjukkan kode pesanan di bawah ini untuk melunasi tagihan Anda.</p>
          </div>

          <div class="tn-cut" aria-hidden="true"><i></i><span></span><i></i></div>

          <div class="tn-body">
            <div class="tn-state" id="tnState" role="status" aria-live="polite"><span class="tn-dot"></span><b id="tnStateText">Menunggu pembayaran di kasir</b></div>
            <small>TOTAL YANG HARUS DIBAYAR</small>
            <strong class="tn-total"><?= rp($cart['total']) ?></strong>

            <div class="tn-ref">
              <div>
                <small>KODE PESANAN</small>
                <b id="refCode"><?= e($ref) ?></b>
              </div>
              <button type="button" class="tn-copy" id="btnCopy" aria-label="Salin kode pesanan"><i data-ico="link"></i><span>Salin</span></button>
            </div>

            <div class="tn-meta">
              <div><small>Meja</small><b><?= e($meja) ?></b></div>
              <div><small>Pesanan</small><b><?= (int) $cart['items'] ?> item</b></div>
              <div><small>Metode</small><b>Tunai</b></div>
            </div>
          </div>
        </section>

        <section class="app-card tn-steps">
          <h2><i data-ico="note"></i>Cara Membayar</h2>
          <ol>
            <li>
              <span class="tn-n">1</span>
              <div><b>Datang ke kasir</b><p>Kasir berada di area depan <?= e(APP_NAME) ?>. Bawa uang tunai sesuai total tagihan.</p></div>
            </li>
            <li>
              <span class="tn-n">2</span>
              <div><b>Sebutkan Meja <?= e($meja) ?> &amp; kode <?= e($ref) ?></b><p>Tunjukkan layar ini agar kasir dapat menemukan pesanan Anda dengan cepat.</p></div>
            </li>
            <li>
              <span class="tn-n">3</span>
              <div><b>Lunasi &amp; terima struk</b><p>Kasir mengonfirmasi pembayaran, lalu pesanan Anda diproses dapur.</p></div>
            </li>
          </ol>
        </section>

      </div>

      <div class="tn-col tn-col--side">

        <section class="app-card detail">
          <div class="detail-head">
            <h2><i data-ico="receipt"></i>Rincian Pembayaran</h2>
            <span>Meja <?= e($meja) ?></span>
          </div>
          <div class="app-row"><span>Subtotal Hidangan <small>(<?= (int) $cart['items'] ?> item)</small></span><b><?= rp($cart['subtotal']) ?></b></div>
          <?php if (!empty($cart['diskon'])): ?><div class="app-row"><span>Voucher <?= e($cart['voucher']['kode'] ?? '') ?></span><b>− <?= rp((int) $cart['diskon']) ?></b></div><?php endif; ?>
          <div class="app-row"><span>PB1 &amp; Servis Resto (<?= (int) (PAJAK_SERVIS * 100) ?>%)</span><b><?= rp($cart['pajak']) ?></b></div>
          <?php if ($cart['pembulatan'] !== 0): ?><div class="app-row"><span>Pembulatan</span><b><?= e(rp_selisih($cart['pembulatan'])) ?></b></div><?php endif; ?>
          <div class="grand">
            <div><small>TOTAL YANG HARUS DIBAYAR</small><strong><?= rp($cart['total']) ?></strong></div>
            <span class="netto"><i data-ico="cash"></i>Tunai</span>
          </div>
        </section>

        <p class="notice tn-note"><i data-ico="info"></i><span>Pesanan Anda <b>sudah tercatat di kasir</b> dan akan diproses dapur setelah pembayaran dikonfirmasi. Halaman ini otomatis berpindah ke Status Pesanan begitu kasir menandai <b>Lunas</b>.</span></p>

        <a class="btn-main tn-go" id="btnLanjut" href="<?= e($urlLanjut) ?>"><span>Lanjut ke Status Pesanan</span><i data-ico="arrow"></i></a>

        <!-- Ganti metode pembayaran -->
        <section class="app-card tn-switch">
          <div class="tn-switch-head"><i data-ico="swap"></i><div><b>Ingin ganti metode pembayaran?</b><small>Pesanan tunai di kasir akan dibatalkan, isi keranjang tetap aman.</small></div></div>
          <div class="tn-switch-btns">
            <a class="tn-opt" href="<?= e(url('payment')) ?>"><span class="tn-opt-ico"><i data-ico="qr"></i></span><b>QRIS</b><small>Bayar instan</small></a>
            <a class="tn-opt" href="<?= e($urlKartu) ?>"><span class="tn-opt-ico"><i data-ico="card"></i></span><b>Kartu</b><small>EDC di meja</small></a>
          </div>
          <a class="app-btn app-btn--soft tn-all" href="<?= e(url('checkout')) ?>"><i data-ico="back"></i> Kembali ke Pilihan Metode</a>
        </section>

        <p class="help"><i data-ico="bell"></i><span>Tidak bisa ke kasir? <a href="#" id="btnCall">Panggil Pelayan ke Meja <?= e($meja) ?></a></span></p>
      </div>

    </div>
  </main>
