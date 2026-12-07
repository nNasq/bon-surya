<?php /* Tombol keluar (POST + CSRF). Variabel: $cls (kelas tombol), $label (opsional), $wrapStyle (opsional) */ ?>
<form class="lo-form" method="post" action="<?= e(url('login/logout')) ?>"<?= !empty($wrapStyle) ? ' style="' . e($wrapStyle) . '"' : '' ?>>
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <button type="submit" class="<?= e($cls ?? '') ?>"><?= e($label ?? 'Keluar') ?></button>
</form>
