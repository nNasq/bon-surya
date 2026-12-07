<div class="pl">
  <header class="pl-top">
    <h1>Pelayan</h1>
    <span class="pl-sub">Halo, <?= e($profil['nama']) ?> · Shift <?= e($profil['shift']) ?></span>
    <div class="pl-pills">
      <span class="pl-pill">Kosong <b id="cKosong"><?= $n['kosong'] ?></b></span>
      <span class="pl-pill">Terisi <b id="cTerisi"><?= $n['terisi'] ?></b></span>
      <span class="pl-pill">Antar <b id="cAntar"><?= $n['antar'] ?></b></span>
      <span class="pl-pill">Bantuan <b id="cBantuan"><?= $n['bantuan'] ?></b></span>
    </div>
    <?php partial('templates/logout', ['cls' => 'pl-out']); ?>
    <time class="pl-clock" id="plClock">--.--</time>
  </header>

  <main class="container-fluid pl-main">
    <div class="row g-4 g-xl-5">
      <section class="pl-col col-12 col-lg-4">
        <div class="pl-h"><h2>Denah Meja</h2></div>
        <div class="pl-floor" id="floor"></div>
        <p class="pl-legend"><span><i class="lg-k"></i>Kosong</span><span><i class="lg-t"></i>Terisi</span><span><i class="lg-a"></i>Siap antar</span><span><i class="lg-b"></i>Bantuan</span></p>
        <div id="alerts" class="pl-alerts"></div>
      </section>

      <section class="pl-col col-12 col-lg-4">
        <div class="pl-h"><h2>Status Meja</h2></div>
        <article class="pl-card pl-order" id="orderCard">
          <h3 id="oTitle">Pilih meja</h3>
          <p class="pl-meta" id="oMeta">Ketuk salah satu meja di denah untuk melihat atau mengubah statusnya.</p>
          <button type="button" class="pl-kodebox" id="oKode" aria-label="Tandai meja kosong">
            <span id="oKodeNo">KODE MEJA</span>
            <b id="oKodeVal">----</b>
            <em id="oKodeAksi">Tekan untuk tandai kosong</em>
          </button>
          <div class="pl-tabs" id="oStatus">
            <button data-s="kosong">Kosong</button><button data-s="terisi">Terisi</button><button data-s="makan">Sedang makan</button>
          </div>
          <p class="pl-note" id="oHint"><small>Meja otomatis berstatus <b>Terisi</b> saat pelanggan memesan lewat QR, dan <b>Siap diantar</b> saat dapur selesai memasak. Meja baru bisa dikosongkan setelah semua pesanannya diantar dan dibayar.</small></p>
          <div id="oOrders" class="pl-meta"></div>
        </article>
      </section>

      <section class="pl-col col-12 col-lg-4">
        <div class="pl-h"><h2>Antar Pesanan</h2><span class="pl-count" id="hAntar"><?= $n['antar'] ?></span></div>
        <div id="antarList" class="pl-antar"></div>
        <p class="pl-none" id="antarNone" hidden>Tidak ada pesanan untuk diantar.</p>
        <article class="pl-card pl-shift">
          <h3>Ringkasan Shift Pelayan</h3>
          <dl id="shiftList"></dl>
          <p class="pl-shift-b"><span>Bantuan diterima</span><b id="sBantuan"></b></p>
        </article>
      </section>
    </div>
  </main>
</div>

<script type="application/json" id="plData"><?= json_encode($plData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
