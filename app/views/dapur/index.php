<div class="dp">
  <header class="dp-top">
    <h1>Dapur</h1>
    <span class="dp-sub">Antrean pesanan · Hari ini</span>
    <div class="dp-pills">
      <span class="dp-pill">Baru <b id="cBaru"><?= $n['baru'] ?></b></span>
      <span class="dp-pill">Diproses <b id="cMasak"><?= $n['masak'] ?></b></span>
      <span class="dp-pill">Siap <b id="cSiap" class="is-plain"><?= $n['siap'] ?></b></span>
      <span class="dp-pill">Rata-rata <b class="is-plain" id="cRata"><?= $rataMenit ?> mnt</b></span>
    </div>
    <button class="dp-stok-btn" id="btnStok" type="button" data-bs-toggle="modal" data-bs-target="#dlgStok">Stok Menu <b id="cStokWarn" hidden></b></button>
    <?php partial('templates/logout', ['cls' => 'dp-out']); ?>
    <time class="dp-clock" id="dpClock">--.--</time>
  </header>

  <main class="container-fluid dp-main">
    <div class="row g-4 g-xl-5">
    <section class="dp-col col-12 col-lg-4" data-col="baru">
      <div class="dp-h dp-h--baru"><h2>Pesanan Baru</h2><span class="dp-count" id="hBaru"><?= $n['baru'] ?></span></div>
      <div class="dp-list" id="listBaru"></div>
      <p class="dp-empty" data-empty="baru" hidden>Tidak ada pesanan baru.</p>
    </section>
    <section class="dp-col col-12 col-lg-4" data-col="masak">
      <div class="dp-h dp-h--masak"><h2>Sedang Dimasak</h2><span class="dp-count" id="hMasak"><?= $n['masak'] ?></span></div>
      <div class="dp-list" id="listMasak"></div>
      <p class="dp-empty" data-empty="masak" hidden>Belum ada yang dimasak.</p>
    </section>
    <section class="dp-col col-12 col-lg-4" data-col="siap">
      <div class="dp-h dp-h--siap"><h2>Siap Disajikan</h2><span class="dp-count dp-count--siap" id="hSiap"><?= $n['siap'] ?></span></div>
      <div class="dp-list" id="listSiap"></div>
      <p class="dp-hint">Pesanan yang ditandai siap akan muncul di layar pelayan untuk diantar, dan statusnya ikut berubah di halaman pelacakan pelanggan.</p>
    </section>
    </div>
  </main>
</div>
<div class="modal fade dp-modal" id="dlgStok" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-body">
        <div class="dp-stok-head"><h3>Stok Menu</h3><button type="button" class="dp-stok-x" data-bs-dismiss="modal" aria-label="Tutup">×</button></div>
        <p class="dp-stok-sub">Angka stok sama dengan halaman Data Menu admin. Stok 0 membuat menu otomatis hilang dari layar pelanggan.</p>
        <input class="dp-stok-search" id="stokSearch" type="search" placeholder="Cari menu..." autocomplete="off" aria-label="Cari menu">
        <div class="dp-stok-filter" id="stokFilter"><button data-f="all" class="is-on">Semua</button><button data-f="low">Kritis</button><button data-f="out">Habis</button></div>
        <ul class="dp-stok-list" id="stokList"></ul>
      </div>
    </div>
  </div>
</div>
<script type="application/json" id="dpData"><?= json_encode($dpData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
