<?php
/* Banner promo di halaman Pilih Menu. Isi dari tabel pbl_banners (diatur admin di /admin/banner).
 * Satu banner = kartu tunggal; lebih dari satu = carousel geser (scroll-snap) + titik penanda. */
$n = count($banners);
?>
<section class="promo-wrap" id="promoWrap" aria-label="Promo"<?= $n > 1 ? ' aria-roledescription="carousel"' : '' ?>>
  <div class="promo-track" id="promoTrack">
    <?php foreach ($banners as $i => $b): ?>
      <article class="promo promo--<?= e($b['tema']) ?>"<?= $n > 1 ? ' role="group" aria-roledescription="slide" aria-label="Promo ' . ($i + 1) . ' dari ' . $n . '"' : '' ?>>
        <?php if ($b['tag'] !== '' || $b['note'] !== ''): ?>
          <div class="promo-top"><?php if ($b['tag'] !== ''): ?><span class="promo-tag"><?= e($b['tag']) ?></span><?php endif; ?><?php if ($b['note'] !== ''): ?><span><?= e($b['note']) ?></span><?php endif; ?></div>
        <?php endif; ?>
        <h2><?= e($b['judul']) ?></h2>
        <?php if ($b['deskripsi'] !== ''): ?><p><?= e($b['deskripsi']) ?></p><?php endif; ?>
        <i class="promo-art" data-ico="<?= e($b['ikon']) ?>" aria-hidden="true"></i>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if ($n > 1): ?>
    <div class="promo-dots" id="promoDots">
      <?php foreach ($banners as $i => $b): ?><button type="button" class="<?= $i === 0 ? 'is-on' : '' ?>" aria-label="Lihat promo <?= $i + 1 ?>"></button><?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
