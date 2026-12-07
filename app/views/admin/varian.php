      <section class="pg-head">
        <div>
          <small class="eyebrow">VARIAN &amp; ADD-ONS</small>
          <h1>Varian &amp; Add-ons</h1>
          <p>Aktifkan atau nonaktifkan varian dan add-on yang tersedia hari ini. Nama, harga tambahan, dan susunan pilihan ditetapkan Owner; perubahan di sini langsung berlaku di layar pelanggan.</p>
        </div>
        <div class="vr-sum"><b><?= (int) $ring['nonaktif'] ?></b> dari <?= (int) $ring['total'] ?> pilihan nonaktif</div>
      </section>

      <?php if (!$vrData['boleh']): ?><p class="flash flash--err" role="alert">Owner menonaktifkan akses ubah menu &amp; persediaan untuk peran Anda. Halaman ini hanya untuk dilihat.</p><?php endif; ?>

      <section class="dm-filter">
        <div class="dm-row">
          <label class="dm-search"><i data-ico="search"></i><input id="vrSearch" type="search" placeholder="Cari menu, varian, atau add-on..." autocomplete="off"></label>
          <div class="pills" id="vrFilter">
            <button class="pill-f is-on" data-s="all">Semua</button>
            <button class="pill-f" data-s="off">Nonaktif saja</button>
            <button class="pill-f" data-s="varian">Varian</button>
            <button class="pill-f" data-s="addon">Add-ons</button>
          </div>
        </div>
      </section>

      <div class="vr-list" id="vrList"></div>
      <p class="dm-none" id="vrNone" hidden>Tidak ada yang cocok.</p>
      <script type="application/json" id="vrData"><?= json_encode($vrData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
