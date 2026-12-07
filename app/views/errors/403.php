<main class="app">
  <div class="empty">
    <i data-ico="lock"></i>
    <h2>Akses ditolak</h2>
    <p>Akun dengan peran <?= e(Auth::LABEL[$role] ?? $role) ?> tidak bisa membuka halaman ini.</p>
    <a class="app-btn app-btn--dark" href="<?= e(url($home)) ?>">Ke halaman <?= e(Auth::LABEL[$role] ?? $role) ?></a>
    <?php partial('templates/logout', ['cls' => 'app-btn app-btn--soft']); ?>
  </div>
</main>
