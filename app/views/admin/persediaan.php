      <section class="pg-head">
        <div>
          <small class="eyebrow">PERSEDIAAN &amp; KETERSEDIAAN</small>
          <h1>Persediaan Menu</h1>
          <p>Tambah, kurangi, atau sesuaikan stok porsi, atur tampil/sembunyi menu, dan catat alasan setiap perubahan.</p>
        </div>
        <a class="btn-line ps-link" href="<?= e(url('admin/monitoring')) ?>">Lihat Monitoring &amp; Riwayat</a>
      </section>

      <?php if (!$psData['boleh']): ?><p class="flash flash--err" role="alert">Owner menonaktifkan akses ubah menu &amp; persediaan untuk peran Anda. Halaman ini hanya untuk dilihat.</p><?php endif; ?>

      <section class="dm-filter">
        <div class="dm-row">
          <label class="dm-search"><i data-ico="search"></i><input id="psSearch" type="search" placeholder="Cari menu..." autocomplete="off"></label>
          <div class="pills" id="psFilter">
            <button class="pill-f is-on" data-s="all">Semua (<span data-n="all"></span>)</button>
            <button class="pill-f" data-s="ok">Tersedia (<span data-n="ok"></span>)</button>
            <button class="pill-f" data-s="low">Kritis (<span data-n="low"></span>)</button>
            <button class="pill-f" data-s="out">Habis (<span data-n="out"></span>)</button>
            <button class="pill-f" data-s="hidden">Disembunyikan (<span data-n="hidden"></span>)</button>
          </div>
        </div>
      </section>

      <section class="ps-table" aria-label="Persediaan menu">
        <div class="ps-th"><span>MENU</span><span>STOK</span><span>STATUS</span><span>TAMPIL KE PELANGGAN</span><span>PENYESUAIAN</span></div>
        <div id="psRows"></div>
        <p class="dm-none" id="psNone" hidden>Tidak ada menu yang cocok.</p>
      </section>

      <div class="modal fade adm-modal" id="dlgStok" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <form id="frmStok" novalidate>
              <div class="modal-body">
                <h3 id="sTitle">Sesuaikan Stok</h3>
                <p class="ps-cur" id="sCur"></p>
                <div class="ps-mode" id="sMode" role="group" aria-label="Jenis penyesuaian">
                  <button type="button" data-m="tambah" class="is-on">Tambah</button>
                  <button type="button" data-m="kurangi">Kurangi</button>
                  <button type="button" data-m="set">Sesuaikan</button>
                </div>
                <label><span id="sQtyL">Jumlah ditambah (porsi)</span><input class="fld" id="sQty" type="number" min="0" max="9999" step="1" inputmode="numeric" required></label>
                <p class="ps-after" id="sAfter"></p>
                <label>Alasan perubahan<select class="fld" id="sAlasan" required></select></label>
                <label>Catatan <small id="sCatWajib"></small><textarea class="fld" id="sCatatan" rows="2" maxlength="200" placeholder="Opsional, mis. nomor nota belanja"></textarea></label>
                <p class="ps-err" id="sErr" role="alert" hidden></p>
                <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand">Simpan</button></div>
              </div>
            </form>
          </div>
        </div>
      </div>
      <script type="application/json" id="psData"><?= json_encode($psData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
