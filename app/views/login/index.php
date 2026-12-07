<div class="lg-wrap">
  <aside class="lg-panel">
    <div class="lg-brand">
      <h1><?= e(APP_NAME) ?></h1>
      <p><?= e(APP_ADDRESS) ?></p>
    </div>

    <details class="lg-dir" open>
      <summary>Halaman tiap peran</summary>
      <ul>
        <?php foreach ($peran as [$nama, $ket, $route]): ?>
          <li>
            <span class="lg-row"><b><?= e($nama) ?></b><i class="lg-dots" aria-hidden="true"></i><code>/<?= e($route) ?></code></span>
            <small><?= e($ket) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="lg-note">Anda otomatis dibuka ke halaman sesuai peran akun. Customer tidak perlu login: cukup scan QR di meja.</p>
    </details>
  </aside>

  <main class="lg-main">
    <form class="lg-form" method="post" action="<?= e(url('login')) ?>" autocomplete="on" novalidate>
      <h2>Masuk staf</h2>
      <p class="lg-lead">Gunakan akun yang dibuat owner untuk shift Anda.</p>

      <?php if ($err): ?>
        <p class="lg-msg lg-msg--err" role="alert"><?= e($err) ?></p>
      <?php elseif ($keluar): ?>
        <p class="lg-msg lg-msg--ok" role="status">Anda sudah keluar.</p>
      <?php endif; ?>

      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

      <label class="lg-field" for="lgUser">
        <span>Username</span>
        <input id="lgUser" name="username" type="text" value="<?= e($username) ?>" maxlength="100"
               autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
      </label>

      <label class="lg-field" for="lgPass">
        <span>Kata sandi</span>
        <span class="lg-pass">
          <input id="lgPass" name="password" type="password" maxlength="200" autocomplete="current-password" required>
          <button type="button" id="lgToggle" aria-controls="lgPass" aria-pressed="false">Tampilkan</button>
        </span>
      </label>

      <button class="lg-submit" type="submit">Masuk</button>
    </form>

    <?php if ($akunDev): ?>
      <details class="lg-dev">
        <ul>
          <?php foreach ($akunDev as [$u, $p]): ?>
            <li><button type="button" data-u="<?= e($u) ?>" data-p="<?= e($p) ?>"><?= e($u) ?></button></li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>
  </main>
</div>
