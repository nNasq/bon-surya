      <section class="pg-head">
        <div>
          <small class="eyebrow">PROMO</small>
          <h1>Loyalty Card</h1>
          <p>Pantau stamp tiap kartu. Pesanan lunas dengan total minimal <b><?= e(rp(LOYALTY_MIN_BELANJA)) ?></b> yang memakai kode kartu mendapat 1 stamp; reward muncul otomatis di stamp tertentu dan ditandai "diambil" setelah diberikan ke customer.</p>
        </div>
        <?php if ($lyData['boleh'] && $siap): ?><button type="button" class="btn-brand" id="lyAdd"><i data-ico="plus"></i> Buat Kartu Baru</button><?php endif; ?>
      </section>

      <?php if (!$siap): ?>
        <p class="flash flash--err" role="alert">Tabel loyalty card belum ada di database. Jalankan <b>database/loyalty.sql</b> di PostgreSQL, lalu muat ulang halaman ini.</p>
      <?php else: ?>
      <?php if (!$lyData['boleh']): ?><p class="flash flash--err" role="alert">Owner menonaktifkan akses kelola loyalty card untuk akun Anda. Halaman ini hanya untuk dilihat.</p><?php endif; ?>
      <p class="flash flash--err" id="lyErr" role="alert" hidden></p>

      <section class="vc-stats">
        <div class="panel"><small>Kartu aktif</small><b id="lyStAktif"><?= (int) $ring['aktif'] ?></b><span>dari <i id="lyStTotal"><?= (int) $ring['total'] ?></i> kartu</span></div>
        <div class="panel"><small>Total stamp diberikan</small><b id="lyStStamp"><?= (int) $ring['stamp'] ?></b><span>dari pesanan ≥ <?= e(rp(LOYALTY_MIN_BELANJA)) ?></span></div>
        <div class="panel"><small>Reward menunggu</small><b id="lyStWait"><?= (int) $ring['menunggu'] ?></b><span>belum diberikan ke customer</span></div>
        <div class="panel"><small>Reward sudah diambil</small><b id="lyStDone"><?= (int) $ring['diklaim'] ?></b><span>total sepanjang waktu</span></div>
      </section>

      <section class="panel ly-rules">
        <div class="ly-rules-h">
          <h2>Reward per stamp</h2>
          <?php if ($lyData['boleh']): ?><button type="button" class="btn-line" id="lyRuleEdit"><i data-ico="edit"></i> Ubah reward</button><?php endif; ?>
        </div>
        <ul id="lyRuleList" class="ly-rule-list"></ul>
        <p class="ly-note">Setelah stamp ke-<?= (int) LOYALTY_STAMP_MAKS ?> kartu dianggap penuh; stamp berikutnya otomatis memulai kartu baru dari 1 (kode kartu tetap sama).</p>
      </section>

      <section class="dm-filter">
        <div class="dm-row">
          <label class="dm-search"><i data-ico="search"></i><input id="lySearch" type="search" placeholder="Cari kode kartu, nama, atau no. HP..." autocomplete="off"></label>
          <div class="pills" id="lyFilter">
            <button class="pill-f is-on" data-s="all">Semua</button>
            <button class="pill-f" data-s="reward">Ada reward menunggu</button>
            <button class="pill-f" data-s="aktif">Aktif</button>
            <button class="pill-f" data-s="nonaktif">Nonaktif</button>
          </div>
        </div>
      </section>

      <section class="ly-grid" id="lyCards" aria-live="polite"></section>
      <p class="dm-none" id="lyNone" hidden>Belum ada kartu yang cocok.</p>

      <!-- Detail kartu: stamp, riwayat, reward, stamp manual -->
      <div class="modal fade adm-modal ly-modal" id="dlgDetail" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
          <div class="modal-content">
            <div class="modal-body">
              <div class="ly-detail-h">
                <div><h3 id="dtKode">—</h3><p id="dtNama"></p></div>
                <button type="button" class="vc-ic" data-bs-dismiss="modal" aria-label="Tutup"><i data-ico="close"></i></button>
              </div>
              <div class="ly-stamps ly-stamps--lg" id="dtStamps"></div>
              <p class="ly-prog" id="dtProg"></p>
              <p class="flash flash--err" id="dtErr" role="alert" hidden></p>

              <h4>Reward</h4>
              <div id="dtReward" class="ly-rw-list"></div>

              <?php if ($lyData['boleh']): ?>
              <h4>Tambah stamp manual</h4>
              <form id="frmStamp" class="ly-inline" novalidate autocomplete="off">
                <input class="fld" id="stPesanan" maxlength="20" placeholder="Kode pesanan, mis. K7M2QX4A" style="text-transform:uppercase" aria-label="Kode pesanan">
                <button type="submit" class="btn-brand" id="stBtn">Beri stamp</button>
              </form>
              <p class="ly-note">Untuk pesanan yang sudah lunas tetapi kodenya belum terpasang saat bayar (syarat total sama: ≥ <?= e(rp(LOYALTY_MIN_BELANJA)) ?>, satu pesanan satu stamp).</p>
              <?php endif; ?>

              <h4>Riwayat stamp</h4>
              <div id="dtHist" class="ly-hist"></div>
            </div>
          </div>
        </div>
      </div>

      <!-- Buat / ubah kartu -->
      <div class="modal fade adm-modal vc-modal" id="dlgKartu" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <form id="frmKartu" novalidate autocomplete="off">
              <div class="modal-body">
                <h3 id="kTitle">Buat Kartu Baru</h3>
                <p class="flash flash--err" id="kErr" role="alert" hidden></p>
                <label>Nama customer (opsional)<input class="fld" id="kNama" maxlength="80" placeholder="mis. Budi"></label>
                <label>No. HP (opsional)<input class="fld" id="kHp" maxlength="20" inputmode="tel" placeholder="mis. 08123456789"></label>
                <p class="ly-note" id="kInfo">Kode kartu dibuat otomatis (mis. BS-K7M2QX) setelah disimpan.</p>
                <label class="vc-sw"><span>Kartu aktif</span><span class="switch"><input type="checkbox" id="kAktif" checked><span></span></span></label>
                <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand" id="kSave">Simpan</button></div>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- Ubah nama reward -->
      <div class="modal fade adm-modal vc-modal" id="dlgAturan" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <form id="frmAturan" novalidate autocomplete="off">
              <div class="modal-body">
                <h3>Ubah Reward</h3>
                <p class="flash flash--err" id="aErr" role="alert" hidden></p>
                <div id="aFields"></div>
                <p class="ly-note">Hanya berlaku untuk reward yang didapat setelah ini; reward yang sudah tercatat tidak berubah.</p>
                <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand" id="aSave">Simpan</button></div>
              </div>
            </form>
          </div>
        </div>
      </div>

      <script type="application/json" id="lyData"><?= json_encode($lyData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      <?php endif; ?>
