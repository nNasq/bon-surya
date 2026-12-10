<?php
/* Isi halaman "Tracking Pembayaran QRIS" (admin & owner). Dirender ulang oleh endpoint polling, jadi hanya berisi data + markup.
 * Variabel: $ring (ringkasan 24 jam), $rows (transaksi terbaru). */
$mulai = fn(?string $t): string => $t ? date('d/m H:i:s', strtotime($t)) : '-';
?>
      <section class="stat-row stat-row--4">
        <article class="stat-card"><small>Berhasil (24 jam)</small><p class="amt-lg"><b class="c-ok"><?= rp((int) $ring['lunas_rp']) ?></b></p><span><?= (int) $ring['lunas_n'] ?> transaksi QRIS lunas</span></article>
        <article class="stat-card"><small>Menunggu Bayar</small><p><b class="c-amber"><?= (int) $ring['tunggu_n'] ?></b> QR</p><span><?= rp((int) $ring['tunggu_rp']) ?> belum dibayar</span></article>
        <article class="stat-card"><small>Kedaluwarsa / Batal</small><p><b><?= (int) $ring['gagal_n'] ?></b></p><span>QR tidak jadi dibayar</span></article>
        <article class="stat-card"><small>Perlu Refund</small><p><b class="<?= $ring['refund_n'] > 0 ? 'c-red' : '' ?>"><?= (int) $ring['refund_n'] ?></b></p><span>Terbayar tapi pesanan sudah batal</span></article>
      </section>

      <section class="panel">
        <h2 class="panel-h">Transaksi QRIS Terbaru <small class="mo-count"><?= count($rows) ?> terakhir · diperbarui otomatis</small></h2>
<?php if (!$rows): ?>
        <p class="mo-ok">Belum ada transaksi QRIS.</p>
<?php else: ?>
        <div class="tbl-scroll">
          <table class="trx">
            <thead><tr><th>Dibuat</th><th>Order Midtrans</th><th>Ref Pesanan</th><th>Meja</th><th class="r">Nominal</th><th>Status</th><th>Dibayar</th></tr></thead>
            <tbody>
<?php foreach ($rows as $r): [$lbl, $cls] = Qris_model::labelStatus((string) $r['status']); ?>
              <tr>
                <td><?= e($mulai($r['created_at'])) ?></td>
                <td><?= e($r['mt_order_id']) ?><?php if (!empty($r['transaction_id'])): ?><br><small title="Transaction ID Midtrans"><?= e(substr((string) $r['transaction_id'], 0, 8)) ?>…</small><?php endif; ?></td>
                <td>#<?= e($r['order_code']) ?></td>
                <td><?= e((string) ($r['meja'] ?? '-')) ?></td>
                <td class="r"><b><?= rp((int) $r['amount']) ?></b></td>
                <td><span class="tp <?= $cls ?>"><?= e($lbl) ?></span></td>
                <td><?= e($mulai($r['paid_at'])) ?></td>
              </tr>
<?php endforeach; ?>
            </tbody>
          </table>
        </div>
<?php endif; ?>
      </section>
