<?php
$q = fn(array $over = []) => url('owner/monitoring', array_filter(array_merge($f, ['hal' => $hal], $over), fn($v) => $v !== '' && $v !== 0));
$badge = ['stok' => 'tp-grey', 'tampil' => 'tp-ok', 'sembunyi' => 'tp-amber', 'opsi_on' => 'tp-ok', 'opsi_off' => 'tp-amber', 'minimum' => 'tp-pink'];
$maksHabis = $habis ? max(array_column($habis, 'kali')) : 1;
$t = $arus['total'];
$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai]);
?>
<section class="ow-head">
  <div>
    <small class="os-eyebrow">MONITORING PERSEDIAAN</small>
    <h1>Monitoring Persediaan</h1>
    <p class="os-lead">Ringkasan stok, notifikasi menipis/habis, laporan stok masuk dan keluar, menu yang paling sering habis, dan riwayat setiap perubahan.</p>
  </div>
  <div class="ow-actions">
    <a class="ow-btn" href="<?= e(url('owner/persediaan')) ?>">Kelola Persediaan</a>
    <a class="ow-btn ow-btn--soft" href="<?= e(url('owner/eksporstok') . '?' . $qs) ?>">Unduh Laporan (CSV)</a>
  </div>
</section>

<section class="stat-row stat-row--4">
  <article class="stat-card"><small>Total Menu</small><p><b><?= (int) $ring['total'] ?></b></p><span><?= (int) $ring['sembunyi'] ?> disembunyikan dari pelanggan</span></article>
  <article class="stat-card"><small>Stok Aman</small><p><b class="c-ok"><?= (int) $ring['aman'] ?></b></p><span>Di atas stok minimum menu</span></article>
  <article class="stat-card"><small>Stok Menipis</small><p><b class="c-amber"><?= (int) $ring['kritis'] ?></b></p><span>Sisa 1 sampai batas stok minimum</span></article>
  <article class="stat-card"><small>Stok Habis</small><p><b class="c-red"><?= (int) $ring['habis'] ?></b></p><span><?= (int) $varian['nonaktif'] ?> varian/add-on nonaktif</span></article>
</section>

<section class="panel">
  <h2 class="panel-h">Notifikasi Stok</h2>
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

<section class="panel">
  <h2 class="panel-h">Periode Laporan</h2>
  <form class="mo-filter" method="get" action="<?= e(url('owner/monitoring')) ?>">
    <label>Dari<input class="fld" type="date" name="dari" value="<?= e($dari) ?>"></label>
    <label>Sampai<input class="fld" type="date" name="sampai" value="<?= e($sampai) ?>"></label>
    <label>Menu (riwayat)<select class="fld" name="menu"><option value="">Semua menu</option><?php foreach ($namaMenu as $id => $n): ?><option value="<?= (int) $id ?>"<?= $f['menu'] === $id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
    <label>Jenis (riwayat)<select class="fld" name="event"><option value="">Semua</option><?php foreach (Stok_model::EVENT as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['event'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    <label>Sumber (riwayat)<select class="fld" name="source"><option value="">Semua</option><?php foreach (Stok_model::SUMBER as $sk => $sl): ?><option value="<?= e($sk) ?>"<?= $f['source'] === $sk ? ' selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?></select></label>
    <div class="mo-fa"><button class="btn-brand" type="submit">Terapkan</button><a class="btn-line" href="<?= e(url('owner/monitoring')) ?>">30 hari terakhir</a></div>
  </form>
</section>

<section class="panel">
  <h2 class="panel-h">Laporan Stok Masuk &amp; Keluar <small class="mo-count"><?= e(date('d/m/Y', strtotime($dari))) ?> – <?= e(date('d/m/Y', strtotime($sampai))) ?></small></h2>
  <div class="os-sum">
    <div><small>Stok masuk</small><b class="c-ok">+<?= (int) $t['masuk'] ?></b></div>
    <div><small>Terjual (pesanan)</small><b><?= (int) $t['terjual'] ?></b></div>
    <div><small>Keluar lain (rusak/waste/koreksi)</small><b class="c-red"><?= (int) $t['lain'] ?></b></div>
    <div><small>Selisih bersih</small><b class="<?= $t['bersih'] >= 0 ? 'c-ok' : 'c-red' ?>"><?= $t['bersih'] >= 0 ? '+' : '' ?><?= (int) $t['bersih'] ?></b></div>
  </div>
  <div class="mo-wrap">
    <table class="mo-tbl">
      <thead><tr><th>Menu</th><th class="r">Stok kini</th><th class="r">Masuk</th><th class="r">Terjual</th><th class="r">Keluar lain</th><th class="r">Selisih</th></tr></thead>
      <tbody>
<?php foreach ($arus['rows'] as $r): ?>
        <tr<?= ($r['masuk'] + $r['terjual'] + $r['lain']) === 0 ? ' class="os-quiet"' : '' ?>>
          <td><b><?= e($r['nama']) ?></b><small><?= e($r['kategori']) ?></small></td>
          <td class="r"><span class="os-chip st-<?= e($r['status']) ?>"><?= (int) $r['stok'] ?></span></td>
          <td class="r"><?= $r['masuk'] > 0 ? '<span class="c-ok">+' . (int) $r['masuk'] . '</span>' : '—' ?></td>
          <td class="r"><?= $r['terjual'] > 0 ? (int) $r['terjual'] : '—' ?></td>
          <td class="r"><?= $r['lain'] > 0 ? '<span class="c-red">' . (int) $r['lain'] . '</span>' : '—' ?></td>
          <td class="r"><b class="<?= $r['bersih'] > 0 ? 'c-ok' : ($r['bersih'] < 0 ? 'c-red' : '') ?>"><?= $r['bersih'] > 0 ? '+' : '' ?><?= (int) $r['bersih'] ?></b></td>
        </tr>
<?php endforeach; ?>
      </tbody>
      <tfoot><tr><td><b>Total</b></td><td></td><td class="r"><b>+<?= (int) $t['masuk'] ?></b></td><td class="r"><b><?= (int) $t['terjual'] ?></b></td><td class="r"><b><?= (int) $t['lain'] ?></b></td><td class="r"><b><?= $t['bersih'] >= 0 ? '+' : '' ?><?= (int) $t['bersih'] ?></b></td></tr></tfoot>
    </table>
  </div>
  <p class="os-note">Terjual dihitung dari pesanan pelanggan yang tercatat sejak fitur ini aktif. Menu yang stoknya tidak dilacak tidak muncul di laporan.</p>
</section>

<section class="panel">
  <h2 class="panel-h">Menu Paling Sering Habis <small class="mo-count">stok turun ke 0 pada periode ini</small></h2>
<?php if (!$habis): ?>
  <p class="mo-ok">Tidak ada menu yang habis pada periode ini.</p>
<?php else: ?>
  <ol class="os-rank">
<?php foreach ($habis as $i => $h): ?>
    <li>
      <span class="os-no"><?= $i + 1 ?></span>
      <div class="os-rk">
        <b><?= e($h['nama']) ?><?php if ($h['habisSekarang']): ?> <span class="tp tp-red">HABIS SEKARANG</span><?php endif; ?></b>
        <small><?= e($h['kategori']) ?> · terakhir habis <?= e($h['terakhir']) ?></small>
        <i class="os-bar"><i style="width:<?= (int) round($h['kali'] / $maksHabis * 100) ?>%"></i></i>
      </div>
      <span class="os-kali"><b><?= (int) $h['kali'] ?></b>x</span>
    </li>
<?php endforeach; ?>
  </ol>
<?php endif; ?>
</section>

<section class="panel">
  <h2 class="panel-h">Riwayat Perubahan <small class="mo-count"><?= (int) $total ?> catatan</small></h2>
  <div class="mo-wrap">
    <table class="mo-tbl">
      <thead><tr><th>Waktu</th><th>Menu</th><th>Jenis</th><th class="r">Perubahan</th><th>Alasan &amp; catatan</th><th>Oleh</th></tr></thead>
      <tbody>
<?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['waktu']) ?></td>
          <td><b><?= e($r['menu']) ?></b><?php if ($r['opsi'] !== ''): ?><small><?= e($r['opsi']) ?></small><?php endif; ?></td>
          <td><span class="tp <?= e($badge[$r['event']] ?? 'tp-grey') ?>"><?= e($r['jenis']) ?></span></td>
          <td class="r"><?php if ($r['event'] === 'minimum'): ?>min <?= $r['lama'] === null ? '—' : (int) $r['lama'] ?> → <b><?= (int) $r['baru'] ?></b><?php elseif ($r['event'] === 'stok'): ?><?= $r['lama'] === null ? '—' : (int) $r['lama'] ?> → <b><?= (int) $r['baru'] ?></b><?php if ($r['selisih'] !== null): ?> <small class="<?= $r['selisih'] >= 0 ? 'c-ok' : 'c-red' ?>"><?= $r['selisih'] >= 0 ? '+' : '' ?><?= (int) $r['selisih'] ?></small><?php endif; ?><?php else: ?>—<?php endif; ?></td>
          <td><?= $r['alasan'] !== '' ? e($r['alasan']) : '—' ?><?php if ($r['catatan'] !== ''): ?><small><?= e($r['catatan']) ?></small><?php endif; ?></td>
          <td><?= e($r['oleh']) ?><small><?= e($r['sumberLabel']) ?></small></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
<?php if (!$rows): ?><p class="dm-none">Belum ada riwayat yang cocok dengan filter.</p><?php endif; ?>
  </div>
<?php if ($halMaks > 1): ?>
  <div class="dm-pager">
    <?php if ($hal > 1): ?><a class="pg-nav" href="<?= e($q(['hal' => $hal - 1])) ?>">Sebelumnya</a><?php endif; ?>
    <span class="mo-pg">Halaman <?= (int) $hal ?> dari <?= (int) $halMaks ?></span>
    <?php if ($hal < $halMaks): ?><a class="pg-nav" href="<?= e($q(['hal' => $hal + 1])) ?>">Berikutnya</a><?php endif; ?>
  </div>
<?php endif; ?>
</section>
