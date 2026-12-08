  <main class="app" data-meja="<?= e($meja) ?>">
    <?php partial('templates/customer_top'); ?>

    <?php if (!$order): ?>
      <div class="empty">
        <i data-ico="receipt"></i>
        <h2>Belum ada pesanan aktif</h2>
        <p>Pesanan yang sudah dibayar akan muncul di sini beserta progres dapurnya.</p>
        <a class="app-btn app-btn--dark" href="<?= e(url('home')) ?>">Lihat Menu</a>
      </div>
    <?php else: $s = $order['sum']; ?>
      <section class="live">
        <div class="live-top"><span class="pill live-pill"><span class="dot"></span>LIVE TRACKER</span><span><?= e($order['ref']) ?></span></div>
        <h2>Pesanan Meja <?= e($meja) ?> telah masuk!</h2>
        <p>Duduk manis, nikmati suasana sejuk Malang. Barista &amp; Dapur <?= e(APP_NAME) ?> sedang menyiapkan pesanan Anda dengan penuh kehangatan.</p>
      </section>

      <section class="app-card sec">
        <div class="eta"><div><small>Estimasi tiba di meja</small><strong>8 – 12 Menit</strong></div><span class="m-ico"><i data-ico="stopwatch"></i></span></div>
        <?php $now = $prog['stage'] ?? 1; $st = fn(int $i) => $i < $now || ($i === 4 && $now === 4) ? 'done' : ($i === $now ? 'now' : ''); ?>
        <ol class="steps" id="steps" data-stage="<?= (int) $now ?>">
          <li class="<?= $st(0) ?: 'done' ?>"><span class="dotx"><i data-ico="tick"></i></span><div><b>Pesanan Diterima <small><?= e($order['jam']) ?> WIB</small></b><p><?= ($prog['bayar'] ?? '') === 'paid' ? 'Pembayaran ' . e($label[$order['metode']]) . ' sudah tercatat. Pesanan masuk antrean dapur.' : ($order['metode'] === 'tunai' ? 'Pesanan akan diproses dapur setelah pembayaran tunai dikonfirmasi kasir.' : ($order['metode'] === 'kartu' ? 'Pembayaran debit menunggu konfirmasi. Pelayan/kasir akan datang ke meja Anda membawa mesin EDC, lalu pesanan diproses dapur.' : 'Pesanan masuk antrean dapur. Pembayaran ' . e($label[$order['metode']]) . ' belum dikonfirmasi kasir.')) ?></p></div></li>
          <li class="<?= $st(1) ?>"><span class="dotx"><i data-ico="pot"></i></span><div><b>Sedang Diracik &amp; Dimasak <?= $now === 1 ? '<em>Proses</em>' : '' ?></b><p><?= $now === 1 && !empty($prog['masak']) ? 'Barista dan dapur sedang menyiapkan ' . (int) $order['sum']['items'] . ' hidangan Anda.' : 'Barista dan dapur akan segera menyiapkan ' . (int) $order['sum']['items'] . ' hidangan Anda.' ?></p><?php if ($now === 1): ?><span class="chips2"><span class="pill"><i data-ico="cup"></i> Bar Barista</span><span class="pill"><i data-ico="flame"></i> Dapur Utama</span></span><?php endif; ?></div></li>
          <li class="<?= $st(2) ?>"><span class="dotx"><i data-ico="cloche"></i></span><div><b>Siap Diantar ke Meja <?= e($meja) ?></b><p>Pelayan <?= e(APP_NAME) ?> akan langsung membawakan ke meja Anda.</p></div></li>
          <li class="<?= $st(3) ?>"><span class="dotx"><i data-ico="walk"></i></span><div><b>Sedang Diantar ke Meja <?= e($meja) ?> <?= $now === 3 ? '<em>Proses</em>' : '' ?></b><p>Pelayan sedang membawa pesanan Anda menuju meja.</p></div></li>
          <li class="<?= $st(4) ?>"><span class="dotx"><i data-ico="smile"></i></span><div><b>Selesai &amp; Selamat Menikmati</b><p>Momen bersantai penuh kelezatan di <?= e(APP_ADDRESS) ?>.</p></div></li>
        </ol>
      </section>

      <section class="app-card sec">
        <div class="sec-head"><h2><i data-ico="receipt"></i> Rincian Menu <small class="h-n">(<?= $s['items'] ?> Item)</small></h2></div>
        <ul class="ord">
          <?php foreach ($order['lines'] as $l): $m = $l['m']; ?>
            <li>
              <span class="menu-photo ph" style="position:relative"><?php if ($m['foto']): ?><img src="<?= e(asset('assets/img/' . $m['foto'])) ?>" alt="" loading="lazy" decoding="async" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:inherit"><?php endif; ?></span>
              <div><b><?= $l['qty'] ?>× <?= e($m['nama']) ?><i><?= rp($l['sum']) ?></i></b><small><?= e($l['label']) ?><?= $l['note'] ? ' • ' . e($l['note']) : '' ?></small></div>
            </li>
          <?php endforeach; ?>
        </ul>
        <div class="ord-sum">
          <div><span>Subtotal</span><span><?= rp($s['subtotal']) ?></span></div>
          <div><span>PB1 Restoran (<?= (int) (PAJAK_SERVIS * 100) ?>%)</span><span><?= rp($s['pajak']) ?></span></div>
          <?php if (($s['pembulatan'] ?? 0) !== 0): ?><div><span>Pembulatan</span><span><?= e(rp_selisih($s['pembulatan'])) ?></span></div><?php endif; ?>
          <div class="grand-l"><span>Total Pembayaran <?= e($label[$order['metode']]) ?></span><span><?= rp($s['total']) ?> (<?= ($prog['bayar'] ?? '') === 'paid' ? 'Lunas' : ($order['metode'] === 'kartu' ? 'Belum dibayar — menunggu pelayan/kasir ke meja' : 'Belum dibayar — bayar di kasir') ?>)</span></div>
        </div>
      </section>

      <button class="call" id="btnCall"><i data-ico="bell"></i><span>Panggil Pelayan ke Meja <?= e($meja) ?></span><i data-ico="chevron"></i></button>
      <div class="st-actions">
        <button class="app-btn app-btn--soft" id="btnStruk" data-lunas="<?= ($prog['bayar'] ?? '') === 'paid' ? '1' : '0' ?>" data-url="<?= e(url('status/struk')) ?>"><i data-ico="receipt"></i> Struk Digital</button>
        <a class="app-btn app-btn--accent" href="<?= e(url('home')) ?>"><i data-ico="plus"></i> Pesan Tambahan</a>
      </div>
      <a class="app-btn app-btn--dark st-split" href="<?= e(url('status/split')) ?>"><i data-ico="group"></i> Split Bill</a>
    <?php endif; ?>
  </main>
  <?php partial('templates/bottom_nav', ['active' => $active]); ?>
