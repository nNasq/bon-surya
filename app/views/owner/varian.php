<section class="ow-head">
  <div>
    <small class="os-eyebrow">MANAJEMEN VARIAN &amp; ADD-ONS</small>
    <h1>Varian &amp; Add-ons</h1>
    <p class="os-lead">Atur varian (pilih 1) dan add-on (boleh lebih dari 1) tiap menu: nama, harga tambahan, dan ketersediaan. Perubahan langsung berlaku di layar pelanggan.</p>
  </div>
  <div class="ow-actions">
    <span class="vr-sum"><b id="vrOff"><?= (int) $ring['nonaktif'] ?></b> dari <span id="vrAll"><?= (int) $ring['total'] ?></span> pilihan nonaktif</span>
    <a class="ow-btn ow-btn--soft" href="<?= e(url('owner/persediaan')) ?>">Persediaan Menu</a>
  </div>
</section>

<p class="os-hint">Pelanggan memakai <b>grup varian pertama</b> sebagai pilihan wajib. Semua grup add-on ditampilkan sebagai tambahan. Grup varian harus selalu menyisakan minimal satu pilihan yang tersedia.</p>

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

<div class="vr-list os-vr" id="vrList"></div>
<p class="dm-none" id="vrNone" hidden>Tidak ada yang cocok.</p>

<div class="modal fade adm-modal" id="dlgGrup" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="frmGrup" novalidate>
        <div class="modal-body">
          <h3 id="gTitle">Grup Baru</h3>
          <p class="ps-cur" id="gMenu"></p>
          <label>Nama grup<input class="fld" id="gNama" maxlength="60" required placeholder="mis. Level Gula, Topping"></label>
          <label>Keterangan <small>(opsional)</small><input class="fld" id="gSub" maxlength="100" placeholder="mis. Pilih 1"></label>
          <label>Jenis
            <select class="fld" id="gJenis">
              <option value="varian">Varian — pelanggan wajib pilih 1</option>
              <option value="addon">Add-on — boleh pilih lebih dari 1</option>
            </select>
          </label>
          <p class="ps-err" id="gErr" role="alert" hidden></p>
          <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand">Simpan</button></div>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade adm-modal" id="dlgOpsi" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="frmOpsi" novalidate>
        <div class="modal-body">
          <h3 id="oTitle">Pilihan Baru</h3>
          <p class="ps-cur" id="oGrup"></p>
          <label>Nama<input class="fld" id="oNama" maxlength="60" required placeholder="mis. Less Sugar, Extra Shot"></label>
          <label>Deskripsi <small>(opsional)</small><input class="fld" id="oDesk" maxlength="120"></label>
          <label>Harga tambahan (Rp)<input class="fld" id="oHarga" type="number" min="0" step="500" inputmode="numeric" value="0" required></label>
          <p class="ps-err" id="oErr" role="alert" hidden></p>
          <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand">Simpan</button></div>
        </div>
      </form>
    </div>
  </div>
</div>
<?php partial('templates/arsip', [
    'arsipJudul' => 'Arsip Grup Varian / Add-on', 'arsipApi' => $arsipApiGrup, 'arsipBoleh' => true,
    'arsipItems' => array_map(fn($a) => ['id' => $a['id'], 'judul' => $a['nama'], 'info' => $a['jenis'] . ' · ' . $a['menu'] . ' · ' . $a['jumlah'] . ' pilihan', 'dihapus' => $a['dihapus']], $arsipGrup),
]); ?>
<?php partial('templates/arsip', [
    'arsipJudul' => 'Arsip Pilihan Varian / Add-on', 'arsipApi' => $arsipApiOpsi, 'arsipBoleh' => true,
    'arsipItems' => array_map(fn($a) => ['id' => $a['id'], 'judul' => $a['nama'], 'info' => $a['menu'] . ' · ' . $a['grup'] . ($a['harga'] > 0 ? ' · +Rp ' . number_format($a['harga'], 0, ',', '.') : ''), 'dihapus' => $a['dihapus']], $arsipOpsi),
]); ?>
<script type="application/json" id="vrData"><?= json_encode($vrData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
