  <main class="app app--bar" data-page="checkout">
    <?php partial('templates/page_top', ['topBack' => $topBack, 'topTitle' => $topTitle, 'meja' => $meja]); ?>

    <section class="app-card sec co-intro">
      <h2>Checkout Pesanan Meja <?= e($meja) ?></h2>
    </section>

    <section class="app-card sec">
      <div class="sec-head"><h2><i data-ico="utensils"></i> Rincian Hidangan</h2></div>
      <div class="app-row"><span><?= $sum['items'] ?> item hidangan</span><b id="coSub"><?= rp($sum['subtotal']) ?></b></div>
      <div class="app-row app-row--disc" id="coDiscRow"<?= $sum['diskon'] > 0 ? '' : ' hidden' ?>><span>Voucher <em id="coDiscKode"><?= e($sum['voucher']['kode'] ?? '') ?></em></span><b id="coDisc">− <?= rp($sum['diskon']) ?></b></div>
      <div class="app-row app-row--sub"><span>Pajak &amp; Layanan (<?= (int) (PAJAK_SERVIS * 100) ?>%)</span><b id="coTax"><?= rp($sum['pajak']) ?></b></div>
      <div class="app-row app-row--sub" id="coRoundRow"<?= $sum['pembulatan'] !== 0 ? '' : ' hidden' ?>><span>Pembulatan</span><b id="coRound"><?= $sum['pembulatan'] !== 0 ? e(rp_selisih($sum['pembulatan'])) : '' ?></b></div>
      <div class="co-total"><div><small>Total Bayar</small><em>Sudah termasuk PPN</em></div><strong id="coGrand"><?= rp($sum['total']) ?></strong></div>
    </section>

    <section class="app-card sec" id="voucherBox">
      <div class="sec-head"><h2><i data-ico="tag"></i> Kode Voucher</h2></div>
      <p class="flash-v" id="voucherMsg" role="alert"<?= !empty($voucherPesan) ? '' : ' hidden' ?>><?= e($voucherPesan ?? '') ?></p>

      <div class="voucher-ok" id="voucherOk"<?= $sum['voucher'] ? '' : ' hidden' ?>>
        <i data-ico="tick"></i>
        <div><b id="voucherOkKode"><?= e($sum['voucher']['kode'] ?? '') ?></b><small id="voucherOkNama"><?= e($sum['voucher']['nama'] ?? '') ?></small></div>
        <button type="button" class="pill pill--del" id="btnVoucherDel">Lepas</button>
      </div>

      <div class="promo-in" id="voucherForm"<?= $sum['voucher'] ? ' hidden' : '' ?>>
        <input id="promoCode" type="text" placeholder="Masukkan kode voucher" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="30">
        <button type="button" class="app-btn app-btn--accent" id="btnPromo">Pakai</button>
      </div>
      <p class="notice"><i data-ico="star"></i><span>Punya kode voucher dari resto? Masukkan di sini untuk mendapat potongan harga. Syarat (minimal belanja, masa berlaku) mengikuti voucher.</span></p>
    </section>

    <section class="app-card sec" id="loyaltyBox">
      <div class="sec-head"><h2><i data-ico="star"></i> Kartu Loyalty</h2></div>
      <p class="flash-v" id="loyaltyMsg" role="alert" hidden></p>

      <div id="loyaltyOk"<?= $kartu ? '' : ' hidden' ?>>
        <div class="voucher-ok">
          <i data-ico="tick"></i>
          <div><b><?= e($kartu['kode'] ?? '') ?></b><small><?= e(($kartu['nama'] ?? '') !== '' ? $kartu['nama'] . ' · ' : '') ?><?= (int) ($kartu['stamp'] ?? 0) ?>/<?= (int) LOYALTY_STAMP_MAKS ?> stamp</small></div>
          <button type="button" class="pill pill--del" id="btnLoyaltyDel">Lepas</button>
        </div>
        <?php if ($kartu): ?>
          <div class="ly-mini" aria-hidden="true">
            <?php for ($i = 1; $i <= LOYALTY_STAMP_MAKS; $i++): ?><span class="<?= $i <= $kartu['stamp'] ? 'on' : '' ?>"><?= $i <= $kartu['stamp'] ? '★' : $i ?></span><?php endfor; ?>
          </div>
          <?php if ($sum['total'] >= LOYALTY_MIN_BELANJA): ?>
            <p class="notice notice--ok"><i data-ico="star"></i><span>Pesanan ini <b>mendapat 1 stamp</b> setelah pembayaran lunas.<?php if ($kartu['berikut'] && $kartu['stamp'] < LOYALTY_STAMP_MAKS): ?> Stamp ke-<?= (int) $kartu['berikut']['stamp'] ?> memberi <b><?= e($kartu['berikut']['reward']) ?></b>.<?php endif; ?></span></p>
          <?php else: ?>
            <p class="notice"><i data-ico="info"></i><span>Total pesanan minimal <b><?= e(rp(LOYALTY_MIN_BELANJA)) ?></b> untuk mendapat 1 stamp. Tambah <b><?= e(rp(LOYALTY_MIN_BELANJA - $sum['total'])) ?></b> lagi.</span></p>
          <?php endif; ?>
          <?php if ($kartu['reward']): ?><p class="notice notice--ok"><i data-ico="star"></i><span>Anda punya <b><?= count($kartu['reward']) ?> reward</b> yang belum diambil (<?= e(implode(', ', array_column($kartu['reward'], 'nama'))) ?>). Tunjukkan kartu ke kasir.</span></p><?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="promo-in" id="loyaltyForm"<?= $kartu ? ' hidden' : '' ?>>
        <input id="loyaltyCode" type="text" placeholder="Kode kartu, mis. BS-K7M2QX" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20">
        <button type="button" class="app-btn app-btn--accent" id="btnLoyalty">Pakai</button>
      </div>
      <p class="notice"><i data-ico="star"></i><span>Punya kartu loyalty? Masukkan kodenya agar pesanan ini dihitung sebagai stamp (total pesanan minimal <?= e(rp(LOYALTY_MIN_BELANJA)) ?>). Reward didapat di stamp ke-4, 6, dan 10.</span></p>
    </section>

    <div class="sec-head"><h2><i data-ico="cash"></i> Metode Pembayaran</h2><small>Pilih salah satu</small></div>
    <?php if (!empty($bayarPesan)): ?><p class="flash-v" role="alert"><?= e($bayarPesan) ?></p><?php endif; ?>
    <div class="methods" id="methods">
      <?php foreach ($metode as $i => [$k, $ic, $nama, $ket, $badge]): ?>
        <label class="app-card method">
          <input type="radio" name="metode" value="<?= $k ?>" <?= $i === 0 ? 'checked' : '' ?>>
          <span class="m-ico"><i data-ico="<?= $ic ?>"></i></span>
          <span class="m-t"><b><?= e($nama) ?> <?php if ($badge): ?><em><?= e($badge) ?></em><?php endif; ?></b><small><?= e($ket) ?></small></span>
          <span class="opt-mark"><i data-ico="tick"></i></span>
        </label>
      <?php endforeach; ?>
    </div>
  </main>

  <div class="action-bar above-nav">
    <a class="btn-main" id="payBtn" href="<?= e(url(['qris' => 'payment', 'kartu' => 'payment/debit', 'tunai' => 'payment/tunai'][$metode[0][0]] ?? 'payment')) ?>"><span>Pesan &amp; Bayar Sekarang</span><b><?= rp($sum['total']) ?></b></a>
  </div>
  <?php partial('templates/bottom_nav', ['active' => 'pesanan']); ?>
