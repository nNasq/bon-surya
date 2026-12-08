<main class="app">
  <div class="empty">
    <i data-ico="info"></i>
    <h2>Terjadi kesalahan</h2>
    <p>Sistem sedang bermasalah. Coba muat ulang beberapa saat lagi.</p>
    <?php if (!empty($errId)): ?><p><small>Kode galat: <code><?= e($errId) ?></code></small></p><?php endif; ?>
    <?php if (!empty($detail)): ?><p><code style="white-space:pre-wrap;word-break:break-word"><?= e($detail) ?></code></p><?php endif; ?>
  </div>
</main>
