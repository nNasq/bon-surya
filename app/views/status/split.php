  <main class="app app--pay" data-meja="<?= e($meja) ?>">
    <header class="pay-top">
      <a class="back" href="<?= e(url('status')) ?>" aria-label="Kembali"><i data-ico="back"></i></a>
      <div class="pay-title"><span>Hitung Patungan</span></div>
      <span class="table-badge"><i data-ico="table"></i><?= e($meja) ?></span>
    </header>

    <section class="sp-total">
      <small><i data-ico="receipt"></i> TOTAL TAGIHAN MEJA <?= e($meja) ?></small>
      <strong><?= rp($sum['total']) ?></strong>
      <span><?= $sum['items'] ?> pesanan • sudah termasuk pajak &amp; layanan <?= (int) (PAJAK_SERVIS * 100) ?>%</span>
    </section>

    <p class="sp-note"><i data-ico="bell"></i><span>Halaman ini <b>hanya kalkulator</b>. Pembayaran tetap satu tagihan untuk seluruh pesanan, jadi satu orang membayar lalu teman-teman menyelesaikan bagiannya sendiri.</span></p>

    <div class="tabs" role="tablist">
      <button class="is-active" role="tab" data-mode="rata"><i data-ico="group"></i> Bagi Rata</button>
      <button role="tab" data-mode="item"><i data-ico="utensils"></i> Pilih per Item</button>
    </div>

    <section class="app-card sec" id="paneRata">
      <div class="sec-head"><div><h2>Simulasi Patungan</h2><small>Berapa orang yang ikut patungan?</small></div>
        <div class="stepper"><button id="nMinus" aria-label="Kurangi orang"><i data-ico="minus"></i></button><span id="cnt">4</span><button class="plus" id="nPlus" aria-label="Tambah orang"><i data-ico="plus"></i></button></div>
      </div>
      <div class="share"><span class="m-ico"><i data-ico="cash"></i></span><div><small>Porsi tiap orang</small><b id="share">Rp 0</b> / orang</div><em id="pass"></em></div>
    </section>

    <section class="app-card sec" id="paneItem" hidden>
      <div class="sec-head"><div><h2>Pilih per Item</h2><small>Tentukan siapa yang menanggung tiap menu</small></div>
        <div class="stepper"><button id="nMinus2" aria-label="Kurangi orang"><i data-ico="minus"></i></button><span id="cnt2">4</span><button class="plus" id="nPlus2" aria-label="Tambah orang"><i data-ico="plus"></i></button></div>
      </div>
      <ul class="assign" id="assign"></ul>
    </section>

    <div class="sec-head"><h2>Hasil Hitungan</h2><small id="partCount"></small></div>
    <ul class="people" id="people"></ul>

    <section class="split-share" id="btnShare" role="button" tabindex="0">
      <span class="m-ico"><i data-ico="share"></i></span>
      <div><b>Bagikan Hasil Hitungan</b><small>Kirim rincian pembagian sebagai teks, misalnya ke WhatsApp Grup</small></div>
      <i data-ico="chevron"></i>
    </section>
  </main>

  <div class="action-bar">
    <div class="prog"><b>Pembayaran meja tetap 1 tagihan</b><span><?= rp($sum['total']) ?></span></div>
    <a class="btn-main" href="<?= e(url('status')) ?>"><span><i data-ico="receipt"></i> Kembali ke Status Pesanan</span></a>
  </div>
  <script>window.SPLIT = <?= json_encode($splitData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
