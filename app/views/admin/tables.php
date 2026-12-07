      <section class="alert-bar" id="alertBar">
        <div class="alert-txt">
          <p><span class="tag"><?= e($al['tag']) ?></span><small>• <?= e($al['ago']) ?></small></p>
          <h2><?= e($al['teks']) ?></h2>
        </div>
        <div class="alert-act">
          <button class="btn-white" id="btnRespond" data-meja="<?= e($al['meja']) ?>"><i data-ico="eye"></i> Tanggapi Meja <?= e($al['meja']) ?></button>
          <button class="btn-ghost" id="btnDone">Tandai Selesai</button>
        </div>
      </section>

      <section class="stat-row">
        <article class="stat-card"><small>Kapasitas Lantai</small><p><b><?= $ring['total'] ?></b> Meja Aktif</p><span><?= $ring['terisi'] ?> Terisi • <?= $ring['kosong'] ?> Kosong</span></article>
        <article class="stat-card"><small>Menunggu Bayar</small><p><b class="c-red"><?= $ring['bayar'] ?></b> Meja</p><span class="c-red strong">Belum lunas di kasir</span></article>
        <article class="stat-card"><small>Kosong Bersih</small><p><b class="c-amber"><?= $ring['kosong'] ?></b> Tersedia</p><span>Siap dibuka pelanggan</span></article>
      </section>

      <?php foreach ($areaMeja as $area): ?>
        <section class="area">
          <div class="area-head">
            <h2><?= e($area['judul']) ?></h2>
            <?php if ($area['jumlah']): ?><span class="tp tp-grey"><?= e($area['jumlah']) ?></span><?php endif; ?>
            <?php if ($area['ket']): ?><small><?= e($area['ket']) ?></small><?php endif; ?>
          </div>
          <div class="tbl-grid">
            <?php foreach ($area['meja'] as $t): partial('admin/_meja_card', ['t' => $t]); endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>

      <section class="side-row">
        <article class="pop">
          <span class="pop-img ph">menu terlaris</span>
          <div><?php if ($laris): ?><small><span class="dot-warn"></span><?= (int) $laris[1] ?> porsi terjual (30 hari)</small><h3><?= e($laris[0]) ?></h3><?php else: ?><small>Belum ada penjualan</small><h3>-</h3><?php endif; ?></div>
        </article>
        <article class="kds-link">
          <div><small>Status Antrian KDS</small><b><?= $antri ?> Antrian Aktif</b></div>
          <a class="btn-white" href="<?= e(url('admin/kds')) ?>">Buka Layar KDS <i data-ico="arrow"></i></a>
        </article>
      </section>
