      <section class="pg-head">
        <div>
          <small class="eyebrow">PEMBAYARAN ONLINE</small>
          <h1>Tracking Pembayaran QRIS</h1>
          <p>Pantau setiap QR yang dibuat lewat Midtrans: menunggu, berhasil, kedaluwarsa, atau perlu refund.</p>
        </div>
      </section>

      <div id="qrisTrack" data-url="<?= e(url($dataRoute)) ?>">
<?php partial('templates/qris_track', ['ring' => $ring, 'rows' => $rows]); ?>
      </div>
