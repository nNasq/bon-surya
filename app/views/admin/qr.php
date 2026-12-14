<section class="pg-head">
  <div>
    <small class="eyebrow">QR MEJA</small>
    <h1>QR Meja</h1>
    <p>Setiap meja punya <b>kode unik</b> yang diubah menjadi QR. Pelanggan scan QR di meja untuk membuka menu dan memesan; kode yang tercetak di bawah QR dipakai bila kamera bermasalah dan oleh pelayan untuk menandai meja kosong.</p>
  </div>
  <div class="qr-tools">
    <label for="qrBase">Alamat situs untuk pelanggan</label>
    <div class="qr-tools__row">
      <input id="qrBase" class="fld" type="url" inputmode="url" placeholder="https://kafe-anda.com" autocomplete="off" spellcheck="false">
      <button class="btn-white" id="qrAll" type="button"><i data-ico="printer"></i> Cetak Semua</button>
    </div>
    <small id="qrBaseHint">Isi dengan alamat yang bisa dibuka dari HP pelanggan (bukan localhost). Tersimpan di browser ini.</small>
  </div>
</section>

<?php if (!empty($bolehTambah)): ?>
<div class="qr-addbar">
  <button type="button" class="btn-brand" id="mejaAdd"><i data-ico="plus"></i> Tambah Meja</button>
  <small><?= count($meja) ?> meja terdaftar. Meja baru otomatis mendapat kode unik dan QR.</small>
</div>
<script>window.MEJA_API = <?= json_encode(['simpan' => url('admin/mejasimpan'), 'hapus' => url('admin/mejahapus')], JSON_UNESCAPED_SLASHES) ?>;</script>
<div class="modal fade adm-modal" id="dlgMeja" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="frmMeja" novalidate autocomplete="off">
        <div class="modal-body">
          <h3 id="mejaTitle">Tambah Meja</h3>
          <input type="hidden" id="mId" value="">
          <p class="flash flash--err" id="mejaErr" role="alert" hidden></p>
          <label>Nomor meja<input class="fld" id="mNo" maxlength="10" required placeholder="mis. 12 atau A1"></label>
          <label>Area<input class="fld" id="mArea" maxlength="30" list="mAreaList" placeholder="mis. Area Indoor AC"></label>
          <datalist id="mAreaList"><?php foreach ($areaMeja as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist>
          <label>Jumlah kursi<input class="fld" id="mKursi" type="number" min="1" max="50" step="1" value="4" required></label>
          <div class="dlg-act"><button type="button" class="btn-line" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn-brand" id="mejaSave">Simpan</button></div>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<section class="qr-grid" id="qrGrid" aria-label="Daftar QR meja">
<?php foreach ($meja as $t): ?>
  <article class="qr-card" data-id="<?= (int) $t['id'] ?>" data-area="<?= e($t['area']) ?>" data-kursi="<?= (int) $t['kursi'] ?>" data-no="<?= e($t['no']) ?>" data-kode="<?= e($t['kode']) ?>" data-url="<?= e($t['url']) ?>">
    <div class="qr-img" role="img" aria-label="QR meja <?= e($t['no']) ?>"></div>
    <h2>Meja <?= e($t['no']) ?></h2>
    <p class="qr-area"><?= e($t['area']) ?> · <?= (int) $t['kursi'] ?> kursi</p>
    <p class="qr-kode"><?= e($t['kode']) ?></p>
    <p class="qr-cta">Scan untuk memesan</p>
    <div class="qr-act">
      <button class="btn-white" type="button" data-act="print"><i data-ico="printer"></i> Cetak</button>
      <button class="btn-white" type="button" data-act="png"><i data-ico="download"></i> PNG</button>
    </div>
<?php if (!empty($bolehTambah)): ?>
    <div class="qr-act">
      <button class="btn-white" type="button" data-act="edit"><i data-ico="edit"></i> Edit</button>
      <button class="btn-white qr-del" type="button" data-act="del"><i data-ico="trash"></i> Hapus</button>
    </div>
<?php endif; ?>
  </article>
<?php endforeach; ?>
</section>
<?php if (!$meja): ?><p class="dm-none">Belum ada meja.</p><?php endif; ?>

<?php partial('templates/arsip', [
    'arsipJudul' => 'Arsip Meja', 'arsipApi' => $arsipApi, 'arsipBoleh' => !empty($bolehTambah), 'arsipItems' => $arsip,
]); ?>
