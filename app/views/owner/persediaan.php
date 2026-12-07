<section class="ow-head">
  <div>
    <small class="os-eyebrow">MANAJEMEN PERSEDIAAN</small>
    <h1>Persediaan Menu</h1>
    <p class="os-lead">Lihat seluruh stok, tentukan stok minimum tiap menu, sesuaikan stok, dan pantau peringatan menu yang menipis atau habis.</p>
  </div>
  <div class="ow-actions">
    <a class="ow-btn ow-btn--soft" href="<?= e(url('owner/monitoring')) ?>">Monitoring &amp; Riwayat</a>
    <a class="ow-btn ow-btn--soft" href="<?= e(url('owner/varian')) ?>">Varian &amp; Add-ons</a>
  </div>
</section>

<section class="stat-row stat-row--4">
  <article class="stat-card"><small>Total Menu</small><p><b><?= (int) $ring['total'] ?></b></p><span><?= (int) $ring['sembunyi'] ?> disembunyikan dari pelanggan</span></article>
  <article class="stat-card"><small>Stok Aman</small><p><b class="c-ok"><?= (int) $ring['aman'] ?></b></p><span>Di atas stok minimum</span></article>
  <article class="stat-card"><small>Stok Menipis</small><p><b class="c-amber"><?= (int) $ring['kritis'] ?></b></p><span>Sisa 1 sampai batas minimum</span></article>
  <article class="stat-card"><small>Stok Habis</small><p><b class="c-red"><?= (int) $ring['habis'] ?></b></p><span>Otomatis hilang dari layar pelanggan</span></article>
</section>

<section class="panel">
  <h2 class="panel-h">Peringatan Stok</h2>
<?php if (!$peringatan): ?>
  <p class="mo-ok">Semua stok aman. Tidak ada menu yang menipis atau habis.</p>
<?php else: ?>
  <ul class="mo-alerts">
<?php foreach ($peringatan as $p): ?>
    <li class="mo-al is-<?= e($p['status']) ?>">
      <span class="mo-dot"></span>
      <div><b><?= e($p['nama']) ?></b><small><?= e($p['kategori']) ?> · <?= $p['status'] === 'out' ? 'Stok habis' : 'Sisa ' . (int) $p['stok'] . ' porsi' ?> · minimum <?= (int) $p['min'] ?><?= $p['tampil'] ? '' : ' · disembunyikan' ?></small></div>
      <a class="btn-line mo-act" href="<?= e(url('owner/persediaan', ['q' => $p['nama']])) ?>">Atur stok</a>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<section class="dm-filter">
  <div class="dm-row">
    <label class="dm-search"><i data-ico="search"></i><input id="psSearch" type="search" placeholder="Cari menu..." autocomplete="off"></label>
    <div class="pills" id="psFilter">
      <button class="pill-f is-on" data-s="all">Semua (<span data-n="all"></span>)</button>
      <button class="pill-f" data-s="ok">Aman (<span data-n="ok"></span>)</button>
      <button class="pill-f" data-s="low">Menipis (<span data-n="low"></span>)</button>
      <button class="pill-f" data-s="out">Habis (<span data-n="out"></span>)</button>
      <button class="pill-f" data-s="hidden">Disembunyikan (<span data-n="hidden"></span>)</button>
    </div>
  </div>
</section>

<section class="os-table" aria-label="Persediaan menu">
  <div class="os-th"><span>MENU</span><span>STOK</span><span>STOK MINIMUM</span><span>STATUS</span><span>TAMPIL</span><span>PENYESUAIAN</span></div>
  <div id="psRows"></div>
  <p class="dm-none" id="psNone" hidden>Tidak ada menu yang cocok.</p>
</section>

<section class="panel">
  <h2 class="panel-h">Riwayat Pergerakan Stok Terbaru <a class="os-more" href="<?= e(url('owner/monitoring')) ?>">Lihat semua</a></h2>
<?php if (!$terbaru): ?>
  <p class="dm-none">Belum ada riwayat.</p>
<?php else: ?>
  <div class="mo-wrap">
    <table class="mo-tbl">
      <thead><tr><th>Waktu</th><th>Menu</th><th>Jenis</th><th class="r">Perubahan</th><th>Alasan</th><th>Oleh</th></tr></thead>
      <tbody>
<?php foreach ($terbaru as $r): ?>
        <tr>
          <td><?= e($r['waktu']) ?></td>
          <td><b><?= e($r['menu']) ?></b><?php if ($r['opsi'] !== ''): ?><small><?= e($r['opsi']) ?></small><?php endif; ?></td>
          <td><?= e($r['jenis']) ?></td>
          <td class="r"><?php if ($r['event'] === 'minimum'): ?>min <?= $r['lama'] === null ? '—' : (int) $r['lama'] ?> → <b><?= (int) $r['baru'] ?></b><?php elseif ($r['event'] === 'stok'): ?><?= $r['lama'] === null ? '—' : (int) $r['lama'] ?> → <b><?= (int) $r['baru'] ?></b><?php if ($r['selisih'] !== null): ?> <small class="<?= $r['selisih'] >= 0 ? 'c-ok' : 'c-red' ?>"><?= $r['selisih'] >= 0 ? '+' : '' ?><?= (int) $r['selisih'] ?></small><?php endif; ?><?php else: ?>—<?php endif; ?></td>
          <td><?= $r['alasan'] !== '' ? e($r['alasan']) : '—' ?></td>
          <td><?= e($r['oleh']) ?><small><?= e($r['sumberLabel']) ?></small></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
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
