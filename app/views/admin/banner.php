      <section class="pg-head">
        <div>
          <small class="eyebrow">PROMO</small>
          <h1>Banner Promo</h1>
          <p>Atur banner yang tampil di halaman Pilih Menu customer: teks, ikon, warna, urutan, dan jadwal tayang. Perubahan langsung berlaku.</p>
        </div>
        <?php if ($siap && $bnData['boleh']): ?><button type="button" class="btn-brand" id="bnAdd"><i data-ico="plus"></i> Tambah Banner</button><?php endif; ?>
      </section>

      <?php if (!$siap): ?>
        <p class="flash flash--err" role="alert">Tabel banner belum dibuat. Jalankan <b>database/banner.sql</b> di PostgreSQL, lalu muat ulang halaman ini. Sementara itu customer melihat banner bawaan.</p>
      <?php endif; ?>
      <?php if ($siap && !$bnData['boleh']): ?><p class="flash flash--err" role="alert">Owner menonaktifkan akses kelola banner untuk akun Anda. Halaman ini hanya untuk dilihat.</p><?php endif; ?>
      <p class="flash flash--err" id="bnErr" role="alert" hidden></p>

      <?php if ($siap): ?>
      <section class="vc-stats">
        <div class="panel"><small>Sedang tayang</small><b id="bnStTayang"><?= (int) $ring['tayang'] ?></b><span>banner terlihat oleh customer</span></div>
        <div class="panel"><small>Terjadwal</small><b id="bnStJadwal"><?= (int) $ring['terjadwal'] ?></b><span>menunggu tanggal mulai</span></div>
        <div class="panel"><small>Nonaktif / berakhir</small><b id="bnStOff"><?= (int) $ring['nonaktif'] ?></b><span>dari <i id="bnStTotal"><?= (int) $ring['total'] ?></i> banner</span></div>
      </section>

      <p class="bn-hint">Bila ada lebih dari satu banner tayang, customer melihatnya sebagai carousel (maksimal <?= (int) $bnData['tampil'] ?> banner, sesuai urutan di bawah). Bila tidak ada yang tayang, bagian banner disembunyikan.</p>

      <section class="panel bn-panel">
        <div id="bnRows" class="bn-list"></div>
        <p class="dm-none" id="bnNone" hidden>Belum ada banner. Klik “Tambah Banner” untuk membuat yang pertama.</p>
      </section>

      <div class="modal fade adm-modal bn-modal" id="dlgBanner" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <form id="frmBanner" novalidate autocomplete="off">
              <div class="modal-body">
                <h3 id="bnTitle">Tambah Banner</h3>
                <div class="bn-live" id="bnLive" aria-label="Pratinjau banner"></div>
                <p class="flash flash--err" id="bnFormErr" role="alert" hidden></p>
                <label>Judul banner<input class="fld" id="fJudul" maxlength="100" required placeholder="mis. Diskon 15% Manual Brew &amp; Toast"></label>
                <div class="row g-3">
                  <div class="col-6"><label>Label kecil (opsional)<input class="fld" id="fTag" maxlength="40" placeholder="mis. PROMO JAM NGOPI"></label></div>
                  <div class="col-6"><label>Teks info (opsional)<input class="fld" id="fNote" maxlength="60" placeholder="mis. s/d 17:00 WIB"></label></div>
                </div>
                <label>Keterangan singkat (opsional)<input class="fld" id="fDesk" maxlength="120" placeholder="mis. Berlaku untuk semua varian"></label>
                <label>Ikon</label>
                <div class="bn-icons" id="fIkon" role="radiogroup" aria-label="Ikon banner"></div>
                <label>Warna</label>
                <div class="bn-themes" id="fTema" role="radiogroup" aria-label="Warna banner"></div>
                <div class="row g-3">
                  <div class="col-6"><label>Mulai tayang<input class="fld" id="fMulai" type="datetime-local"></label></div>
                  <div class="col-6"><label>Berhenti tayang<input class="fld" id="fSelesai" type="datetime-local"></label></div>
                </div>
                <small class="bn-note">Kosongkan tanggal bila banner boleh tayang terus.</small>
                <label class="vc-sw"><span>Banner aktif</span><span class="switch"><input type="checkbox" id="fAktif" checked><span></span></span></label>
                <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand" id="bnSave">Simpan</button></div>
              </div>
            </form>
          </div>
        </div>
      </div>

<?php partial('templates/arsip', [
    'arsipJudul' => 'Arsip Banner', 'arsipApi' => $arsipApi, 'arsipBoleh' => $bnData['boleh'],
    'arsipItems' => array_map(fn($a) => ['id' => $a['id'], 'judul' => $a['judul'], 'info' => $a['tag'], 'dihapus' => $a['dihapus']], $arsip),
]); ?>
      <script type="application/json" id="bnData"><?= json_encode($bnData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      <?php endif; ?>
