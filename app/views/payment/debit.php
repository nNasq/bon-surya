  <main class="app app--pay app--tunai" data-meja="<?= e($meja) ?>" data-ref="<?= e($ref) ?>" data-cek="<?= e($urlCek) ?>" data-lanjut="<?= e($urlLanjut) ?>" data-label="debit">

    <header class="pay-top">
      <a class="back" href="<?= e(url('checkout')) ?>" aria-label="Kembali ke Checkout"><i data-ico="back"></i></a>
      <div class="pay-title"><span>Bayar Debit</span></div>
      <span class="table-badge"><i data-ico="table"></i><?= e($meja) ?></span>
    </header>

    <div class="tn-layout">

      <div class="tn-col tn-col--main">

        <section class="app-card tn-ticket">
          <div class="tn-hero">
            <span class="tn-hero-ico"><i data-ico="card"></i></span>
            <h1>Pelayan Segera ke Meja Anda</h1>
            <p>Pelayan atau kasir sudah kami beri tahu dan akan datang ke Meja <?= e($meja) ?> membawa mesin EDC. Cukup siapkan kartu debit Anda.</p>
          </div>

          <div class="tn-cut" aria-hidden="true"><i></i><span></span><i></i></div>

          <div class="tn-body">
            <div class="tn-state" id="tnState" role="status" aria-live="polite"><span class="tn-dot"></span><b id="tnStateText">Menunggu konfirmasi pembayaran debit</b></div>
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
              <div><small>Metode</small><b>Debit</b></div>
            </div>
          </div>
        </section>

        <section class="app-card tn-steps">
          <h2><i data-ico="note"></i>Cara Membayar</h2>
          <ol>
            <li>
              <span class="tn-n">1</span>
              <div><b>Tunggu di meja Anda</b><p>Pelayan akan menghampiri Meja <?= e($meja) ?> dengan mesin EDC. Tidak perlu ke kasir.</p></div>
            </li>
            <li>
              <span class="tn-n">2</span>
              <div><b>Gesek / tap kartu debit</b><p>Masukkan PIN pada mesin EDC. Pastikan nominal di mesin sama dengan <?= rp($cart['total']) ?>.</p></div>
            </li>
            <li>
              <span class="tn-n">3</span>
              <div><b>Pembayaran dikonfirmasi</b><p>Setelah pelayan/kasir mengonfirmasi lunas, pesanan Anda langsung diproses dapur.</p></div>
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
            <span class="netto"><i data-ico="card"></i>Debit</span>
          </div>
        </section>

        <p class="notice tn-note"><i data-ico="info"></i><span>Pesanan Anda <b>sudah tercatat dengan status menunggu pembayaran</b> dan akan diproses dapur setelah pelayan/kasir mengonfirmasi pembayaran debit. Halaman ini otomatis berpindah ke Status Pesanan begitu pembayaran <b>Lunas</b>.</span></p>

        <a class="btn-main tn-go" id="btnLanjut" href="<?= e($urlLanjut) ?>"><span>Lanjut ke Status Pesanan</span><i data-ico="arrow"></i></a>

        <section class="app-card tn-switch">
          <div class="tn-switch-head"><i data-ico="swap"></i><div><b>Ingin ganti metode pembayaran?</b><small>Pesanan debit akan dibatalkan dan pelayan tidak jadi ke meja Anda. Isi keranjang tetap aman.</small></div></div>
          <div class="tn-switch-btns">
            <a class="tn-opt" href="<?= e(url('payment')) ?>"><span class="tn-opt-ico"><i data-ico="qr"></i></span><b>QRIS</b><small>Bayar instan</small></a>
            <a class="tn-opt" href="<?= e($urlTunai) ?>"><span class="tn-opt-ico"><i data-ico="cash"></i></span><b>Tunai</b><small>Bayar di kasir</small></a>
          </div>
          <a class="app-btn app-btn--soft tn-all" href="<?= e(url('checkout')) ?>"><i data-ico="back"></i> Kembali ke Pilihan Metode</a>
        </section>

      </div>

    </div>
  </main>
