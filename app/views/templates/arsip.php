<?php
/**
 * Bagian ARSIP: daftar data yang "dihapus" (disembunyikan, bukan dibuang permanen) + tombol Pulihkan.
 * Variabel: $arsipJudul, $arsipItems [[id, judul, info, dihapus]], $arsipApi (URL pulihkan), $arsipBoleh (bool).
 */
$arsipItems = $arsipItems ?? [];
$arsipBoleh = $arsipBoleh ?? true;
?>
<details class="arsip">
  <summary>
    <i data-ico="box"></i>
    <b><?= e($arsipJudul) ?></b>
    <em class="arsip__n"><?= count($arsipItems) ?></em>
  </summary>
  <p class="arsip__hint">Data di sini sudah dihapus dari daftar aktif, tetapi tidak hilang. Anda masih bisa melihat dan memulihkannya.</p>
  <p class="arsip__err" role="alert" hidden></p>
  <?php if (!$arsipItems): ?>
    <p class="arsip__kosong">Arsip masih kosong.</p>
  <?php else: ?>
    <ul class="arsip__list">
      <?php foreach ($arsipItems as $a): ?>
        <li>
          <span class="arsip__txt">
            <b><?= e((string) $a['judul']) ?></b>
            <small><?= e((string) $a['info']) ?><?= $a['info'] !== '' ? ' · ' : '' ?>Dihapus <?= e(date('d/m/Y H:i', (int) strtotime((string) $a['dihapus']))) ?></small>
          </span>
          <?php if ($arsipBoleh): ?>
            <button type="button" class="btn-line arsip__btn" data-arsip-url="<?= e($arsipApi) ?>" data-arsip-id="<?= (int) $a['id'] ?>">Pulihkan</button>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</details>
