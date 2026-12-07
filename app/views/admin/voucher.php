      <section class="pg-head">
        <div>
          <small class="eyebrow">PROMO</small>
          <h1>Kode Voucher</h1>
          <p>Atur kode voucher yang bisa dimasukkan customer saat checkout: jenis potongan, syarat minimal belanja, kuota, dan masa berlaku. Perubahan langsung berlaku.</p>
        </div>
        <?php if ($vcData['boleh']): ?><button type="button" class="btn-brand" id="vcAdd"><i data-ico="plus"></i> Tambah Voucher</button><?php endif; ?>
      </section>

      <?php if (!$vcData['boleh']): ?><p class="flash flash--err" role="alert">Owner menonaktifkan akses kelola voucher untuk akun Anda. Halaman ini hanya untuk dilihat.</p><?php endif; ?>
      <p class="flash flash--err" id="vcErr" role="alert" hidden></p>

      <section class="vc-stats">
        <div class="panel"><small>Voucher aktif</small><b id="vcStAktif"><?= (int) $ring['aktif'] ?></b><span>dari <i id="vcStTotal"><?= (int) $ring['total'] ?></i> voucher</span></div>
        <div class="panel"><small>Total pemakaian</small><b id="vcStPakai"><?= (int) $ring['dipakai'] ?></b><span>kali dipakai customer</span></div>
        <div class="panel"><small>Total potongan</small><b id="vcStPotong"><?= e(rp((int) $ring['potongan'])) ?></b><span>dari pesanan yang tidak dibatalkan</span></div>
      </section>

      <section class="dm-filter">
        <div class="dm-row">
          <label class="dm-search"><i data-ico="search"></i><input id="vcSearch" type="search" placeholder="Cari kode atau nama voucher..." autocomplete="off"></label>
          <div class="pills" id="vcFilter">
            <button class="pill-f is-on" data-s="all">Semua</button>
            <button class="pill-f" data-s="aktif">Aktif</button>
            <button class="pill-f" data-s="nonaktif">Nonaktif</button>
            <button class="pill-f" data-s="selesai">Habis / Kedaluwarsa</button>
          </div>
        </div>
      </section>

      <section class="panel vc-panel">
        <div id="vcRows" class="vc-list"></div>
        <p class="dm-none" id="vcNone" hidden>Belum ada voucher yang cocok.</p>
      </section>

      <div class="modal fade adm-modal vc-modal" id="dlgVoucher" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <form id="frmVoucher" novalidate autocomplete="off">
              <div class="modal-body">
                <h3 id="vcTitle">Tambah Voucher</h3>
                <p class="flash flash--err" id="vcFormErr" role="alert" hidden></p>
                <label>Kode voucher<input class="fld" id="fKode" maxlength="30" required placeholder="mis. HEMAT10" style="text-transform:uppercase"></label>
                <label>Keterangan (opsional)<input class="fld" id="fNama" maxlength="80" placeholder="mis. Promo akhir tahun"></label>
                <div class="row g-3">
                  <div class="col-6"><label>Jenis potongan<select class="fld" id="fTipe"><option value="percent">Persen (%)</option><option value="fixed">Nominal (Rp)</option></select></label></div>
                  <div class="col-6"><label><span id="fNilaiL">Besar diskon (%)</span><input class="fld" id="fNilai" type="number" min="1" step="1" required></label></div>
                </div>
                <label id="fMaksW">Maksimal potongan (Rp, kosongkan bila tanpa batas)<input class="fld" id="fMaks" type="number" min="100" step="100"></label>
                <div class="row g-3">
                  <div class="col-6"><label>Minimal belanja (Rp)<input class="fld" id="fMin" type="number" min="0" step="1000" value="0"></label></div>
                  <div class="col-6"><label>Kuota pemakaian<input class="fld" id="fKuota" type="number" min="1" step="1" placeholder="tanpa batas"></label></div>
                </div>
                <div class="row g-3">
                  <div class="col-6"><label>Mulai berlaku<input class="fld" id="fMulai" type="datetime-local"></label></div>
                  <div class="col-6"><label>Berakhir<input class="fld" id="fSelesai" type="datetime-local"></label></div>
                </div>
                <label class="vc-sw"><span>Voucher aktif</span><span class="switch"><input type="checkbox" id="fAktif" checked><span></span></span></label>
                <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand" id="vcSave">Simpan</button></div>
              </div>
            </form>
          </div>
        </div>
      </div>

<?php partial('templates/arsip', [
    'arsipJudul' => 'Arsip Voucher', 'arsipApi' => $arsipApi, 'arsipBoleh' => $vcData['boleh'],
    'arsipItems' => array_map(fn($a) => ['id' => $a['id'], 'judul' => $a['kode'], 'info' => ($a['nama'] !== '' ? $a['nama'] . ' · ' : '') . 'Pernah dipakai ' . $a['dipakai'] . '×', 'dihapus' => $a['dihapus']], $arsip),
]); ?>
      <script type="application/json" id="vcData"><?= json_encode($vcData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
