<?php
$q = fn(array $over = []) => url('admin/monitoring', array_filter(array_merge($f, ['hal' => $hal], $over), fn($v) => $v !== '' && $v !== 0));
$badge = ['stok' => 'tp-grey', 'tampil' => 'tp-ok', 'sembunyi' => 'tp-amber', 'opsi_on' => 'tp-ok', 'opsi_off' => 'tp-amber'];
?>
      <section class="pg-head">
        <div>
          <small class="eyebrow">MONITORING PERSEDIAAN</small>
          <h1>Monitoring Stok</h1>
          <p>Pantau stok semua menu, peringatan stok menipis atau habis, dan riwayat setiap perubahan.</p>
        </div>
        <a class="btn-brand" href="<?= e(url('admin/persediaan')) ?>">Kelola Persediaan</a>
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
            <div><b><?= e($p['nama']) ?></b><small><?= e($p['kategori']) ?> · <?= $p['status'] === 'out' ? 'Stok habis' : 'Sisa ' . (int) $p['stok'] . ' porsi' ?><?= $p['tampil'] ? '' : ' · disembunyikan' ?></small></div>
            <a class="btn-line mo-act" href="<?= e(url('admin/persediaan', ['q' => $p['nama']])) ?>">Atur stok</a>
          </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </section>

      <section class="panel">
        <h2 class="panel-h">Riwayat Perubahan <small class="mo-count"><?= (int) $total ?> catatan</small></h2>
        <form class="mo-filter" method="get" action="<?= e(url('admin/monitoring')) ?>">
          <label>Menu<select class="fld" name="menu"><option value="">Semua menu</option><?php foreach ($namaMenu as $id => $n): ?><option value="<?= (int) $id ?>"<?= $f['menu'] === $id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
          <label>Jenis<select class="fld" name="event"><option value="">Semua</option><?php foreach (Stok_model::EVENT as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['event'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
          <label>Sumber<select class="fld" name="source"><option value="">Semua</option><?php foreach (Stok_model::SUMBER as $sk => $sl): ?><option value="<?= e($sk) ?>"<?= $f['source'] === $sk ? ' selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?></select></label>
          <label>Dari<input class="fld" type="date" name="dari" value="<?= e($f['dari']) ?>"></label>
          <label>Sampai<input class="fld" type="date" name="sampai" value="<?= e($f['sampai']) ?>"></label>
          <div class="mo-fa"><button class="btn-brand" type="submit">Terapkan</button><a class="btn-line" href="<?= e(url('admin/monitoring')) ?>">Reset</a></div>
        </form>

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
