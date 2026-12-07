  <main class="app app--pay">
    <header class="pay-top">
      <a class="back" href="<?= e(url('checkout')) ?>" aria-label="Kembali"><i data-ico="back"></i></a>
      <div class="pay-title"><span>Pembayaran Gagal</span></div>
      <span class="table-badge"><i data-ico="table"></i><?= e($meja) ?></span>
    </header>

    <section class="app-card gagal">
      <span class="gagal-ico"><i data-ico="stopwatch"></i></span>
      <h1>Waktu Pembayaran Habis</h1>
      <p>Pembayaran QRIS tidak selesai dalam batas waktu, jadi kode QRIS ini sudah <b>tidak berlaku</b>. Mohon jangan dibayar.</p>

      <dl class="gagal-sum">
        <div><dt>Meja</dt><dd><?= e($meja) ?></dd></div>
        <div><dt>Jumlah pesanan</dt><dd><?= (int) $cart['items'] ?> item</dd></div>
        <div><dt>Ref (QRIS lama)</dt><dd>#<?= e($ref) ?></dd></div>
        <div class="tot"><dt>Total tagihan</dt><dd><?= rp($cart['total']) ?></dd></div>
      </dl>

      <p class="gagal-safe"><i data-ico="verified"></i><span>Nomor meja dan isi keranjang Anda <b>tetap tersimpan</b>. Pesanan belum dikirim ke dapur dan belum ada pembayaran yang tercatat.</span></p>

      <a class="app-btn app-btn--dark" href="<?= e($urlBaru) ?>"><i data-ico="refresh"></i> Buat QRIS Baru</a>
      <a class="app-btn app-btn--soft" href="<?= e($urlTunai) ?>"><i data-ico="cash"></i> Bayar Tunai di Kasir</a>
      <a class="app-btn app-btn--soft" href="<?= e(url('checkout')) ?>">Ganti Metode Pembayaran</a>
      <a class="app-btn app-btn--soft" href="<?= e(url('cart')) ?>">Ubah Pesanan</a>

      <p class="gagal-help">Sudah terlanjur transfer? Panggil pelayan dan tunjukkan ref <b>#<?= e($ref) ?></b> agar bisa dicek manual.</p>
    </section>
  </main>
