  <main class="app app--bar" data-page="cart">
    <?php partial('templates/customer_top', ['badge' => $meja]); ?>

    <?php if (!$lines): ?>
      <div class="empty">
        <i data-ico="basket"></i>
        <h2>Keranjang masih kosong</h2>
        <p>Pilih kopi atau makanan dari menu, lalu kembali ke sini.</p>
        <a class="app-btn app-btn--dark" href="<?= e(url('home')) ?>">Lihat Menu</a>
      </div>
    <?php else: ?>
      <section class="app-card sec">
        <div class="sec-head"><h2><i data-ico="bag"></i> Daftar Pembelian</h2><span class="pill pill--soft"><?= count($lines) ?> Menu Terpilih</span></div>

        <div id="cartList" class="cart-list">
          <?php foreach ($lines as $l): $m = $l['m'];
            $edit = url('menu/detail/' . (int) $m['id'], ['line' => $l['lid'], 'from' => 'cart']);
            $more = url('menu/detail/' . (int) $m['id'], ['new' => 1, 'from' => 'cart']); ?>
            <article class="cart-item" data-line="<?= e($l['lid']) ?>">
              <a class="menu-photo ph" href="<?= e($edit) ?>">
                <?php if ($m['foto']): ?><img src="<?= e(asset('assets/img/' . $m['foto'])) ?>" alt="<?= e($m['nama']) ?>" loading="lazy" decoding="async" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:inherit"><?php else: ?>foto<?php endif; ?>
              </a>
              <div class="ci-body">
                <h3><a href="<?= e($edit) ?>"><?= e($m['nama']) ?></a><?php if (($perMenu[$l['mid']] ?? 0) > 1): ?> <small class="ci-no">Porsi ke-<?= $l['no'] ?></small><?php endif; ?></h3>
                <b class="ci-sum"><?= rp($l['sum']) ?></b>
                <?php if ($l['label']): ?><p class="ci-opt"><?= e($l['label']) ?></p><?php endif; ?>
                <?php if ($l['note']): ?><p class="ci-note"><i data-ico="note"></i> Notes: <?= e($l['note']) ?></p><?php endif; ?>
                <div class="ci-actions">
                  <a class="pill pill--accent" href="<?= e($edit) ?>"><i data-ico="note"></i> Ubah Opsi</a>
                  <a class="pill" href="<?= e($more) ?>"><i data-ico="plus"></i> Porsi Lagi</a>
                  <button type="button" class="pill pill--del" data-act="remove">Hapus</button>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <a class="btn-more" href="<?= e(url('home')) ?>"><i data-ico="plus"></i> Tambah Menu Lain ke Meja <?= e($meja) ?></a>
      </section>

      <section class="app-card sec sum">
        <div class="sec-head"><h2><i data-ico="receipt"></i> Rincian Pembayaran</h2></div>
        <div class="app-row"><span>Total Item <small id="sItems">(<?= $sum['items'] ?> item)</small></span><b id="sSub"><?= rp($sum['subtotal']) ?></b></div>
        <?php if ($sum['diskon'] > 0): ?><div class="app-row app-row--disc"><span>Voucher <em><?= e($sum['voucher']['kode']) ?></em></span><b>− <?= rp($sum['diskon']) ?></b></div><?php endif; ?>
        <div class="app-row"><span>Pajak &amp; Layanan (<?= (int) (PAJAK_SERVIS * 100) ?>%)</span><b id="sTax"><?= rp($sum['pajak']) ?></b></div>
        <?php if ($sum['pembulatan'] !== 0): ?><div class="app-row app-row--sub"><span>Pembulatan</span><b><?= e(rp_selisih($sum['pembulatan'])) ?></b></div><?php endif; ?>
        <div class="co-total"><div><small>Total Pembayaran Akhir</small></div><strong id="sGrand"><?= rp($sum['total']) ?></strong></div>
      </section>
    <?php endif; ?>
  </main>

  <?php if ($lines): ?>
  <div class="action-bar above-nav" id="cartAction">
    <div class="action-row">
      <a class="btn-main btn-main--center" href="<?= e(url('checkout')) ?>"><span>Konfirmasi &amp; Bayar Pesanan</span><b id="sTotal"><?= rp($sum['total']) ?></b></a>
    </div>
  </div>
  <?php endif; ?>
  <?php partial('templates/bottom_nav', ['active' => $active]); ?>
