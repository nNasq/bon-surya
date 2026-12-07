<main class="app">
  <div class="empty">
    <i data-ico="info"></i>
    <h2>Terjadi kesalahan</h2>
    <p>Sistem sedang bermasalah. Coba muat ulang beberapa saat lagi.</p>
    <?php if (!empty($detail)): ?><p><code><?= e($detail) ?></code></p><?php endif; ?>
  </div>
</main>
