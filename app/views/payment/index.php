<main class="app app--pay" data-sisa="<?= $sisa ?>" data-gagal="<?= e(url('payment/gagal')) ?>" data-batas="<?= BATAS_BAYAR ?>" data-meja="<?= e($meja) ?>" data-ref="<?= e($ref) ?>" data-cek="<?= e($urlCek) ?>" data-total="<?= e(rp($cart['total'])) ?>">
    
<header class="pay-top">
      <a class="back" href="<?= e(url('checkout')) ?>" aria-label="Kembali"><i data-ico="back"></i></a>
      <div class="pay-title"><span>Payment Method</span></div>
      <span class="table-badge"><i data-ico="table"></i><?= e($meja) ?></span>
      <button class="icon-btn icon-btn--accent" aria-label="Akun"><i data-ico="user"></i></button>
    </header>

    <!-- Ponsel: satu kolom (urutan diatur lewat CSS order). Desktop: QR kiri, rincian kanan. -->
    <div class="pay-layout">

      <div class="pay-col pay-col--qr">
        <section class="app-card qris-card">
          <div class="qris-head">
            <span class="qris-logo">QRIS</span><span class="qris-tag">NASIONAL</span>
            <span class="qris-gpn">GPN &nbsp;Bersama</span>
          </div>

          <div class="qris-total">
            <small>TOTAL NOMINAL MEJA <?= e($meja) ?></small>
            <strong><?= rp($qrTotal) ?></strong>
            <?php if ($qrTotal !== (int) $cart['total']): ?><small>termasuk kode unik <?= rp($qrTotal - (int) $cart['total']) ?> — bayar sesuai nominal ini</small><?php endif; ?>
            <em>Ref Pesanan: <?= e($ref) ?></em>
          </div>

          <div class="qr-box">
            <img id="qrImg" src="<?= e($qrUrl) ?>" alt="Kode QRIS pembayaran">
            <span class="c1"></span><span class="c2"></span>
          </div>

          <?php if (str_contains(MIDTRANS_BASE_URL, 'sandbox')): ?>
          <button type="button" class="app-btn app-btn--dark btn-block" id="btnSim" data-url="<?= e(url('payment/simulasi')) ?>">Simulasi Bayar QRIS (Midtrans Sandbox)</button>
          <p style="font-size:12px">Mode uji coba: sekali klik, pembayaran diproses otomatis lewat simulator Midtrans lalu pesanan langsung berjalan. Jangan pindai QR ini dengan e-wallet atau m-banking asli.</p>
          <details style="font-size:12px;margin-bottom:8px">
            <summary>Simulator manual (cadangan)</summary>
            <form action="https://simulator.sandbox.midtrans.com/v2/qris/payment" method="post" target="_blank" style="margin-top:6px">
              <input type="hidden" name="qrCodeUrl" value="<?= e($qrUrl) ?>">
              <button type="submit" class="app-btn app-btn--soft btn-block">Buka Simulator Midtrans</button>
            </form>
          </details>
          <?php endif; ?>

          <button class="app-btn app-btn--soft btn-block" id="btnSave"><i data-ico="download"></i> Simpan Gambar</button>

          <div class="wallets">
            <p>Dapat dibayar dari m-Banking &amp; Dompet Digital apa saja:</p>
            <ul><?php foreach (['GoPay', 'OVO', 'ShopeePay', 'DANA', 'BCA', 'Mandiri', 'BRI'] as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul>
          </div>
        </section>
      </div>

      <div class="pay-col pay-col--info">
        <section class="timer">
          <div class="timer-head">
            <b><i data-ico="stopwatch"></i>BATAS WAKTU BAYAR</b>
            <span class="timer-clock" id="clock">14:47</span>
          </div>
          <p>Sistem mendeteksi transaksi secara real-time. QRIS otomatis terverifikasi begitu transfer berhasil. Satu pesanan hanya punya satu kode QRIS.</p>
          <div class="timer-bar"><i id="timerBar"></i></div>
        </section>

        <section class="app-card detail">
          <div class="detail-head">
            <h2><i data-ico="receipt"></i>Rincian Pembayaran</h2>
            <span>Meja <?= e($meja) ?></span>
          </div>
          <div class="app-row"><span>Subtotal Hidangan <small>(<?= $cart['items'] ?> item)</small></span><b><?= rp($cart['subtotal']) ?></b></div>
          <?php if (!empty($cart['diskon'])): ?><div class="app-row"><span>Voucher <?= e($cart['voucher']['kode'] ?? '') ?></span><b>− <?= rp((int) $cart['diskon']) ?></b></div><?php endif; ?>
          <div class="app-row"><span>PB1 &amp; Servis Resto (<?= (int) (PAJAK_SERVIS * 100) ?>%)</span><b><?= rp($cart['pajak']) ?></b></div>
          <?php if ($cart['pembulatan'] !== 0): ?><div class="app-row"><span>Pembulatan</span><b><?= e(rp_selisih($cart['pembulatan'])) ?></b></div><?php endif; ?>
          <div class="grand">
            <div><small>TOTAL YANG HARUS DIBAYAR</small><strong><?= rp($cart['total']) ?></strong></div>
            <span class="netto"><i data-ico="check"></i>Pas / Netto</span>
          </div>
        </section>

        <p class="help"><i data-ico="bell"></i><span>Mengalami kendala? <a href="#" id="btnCall">Panggil Pelayan ke Meja <?= e($meja) ?></a></span></p>
      </div>

    </div>
  </main>
