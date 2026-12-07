  <main class="app app--bar">
    <?php partial('templates/page_top', ['topBack' => $topBack, 'topTitle' => $topTitle, 'meja' => $meja]); ?>

    <div class="det-hero ph">
      <?php if ($m['foto']): ?><img src="<?= e(asset('assets/img/' . $m['foto'])) ?>" alt="<?= e($m['nama']) ?>"><?php else: ?>foto menu<?php endif; ?>
    </div>

    <section class="app-card sec">
      <h2 class="det-name"><?= e($m['nama']) ?></h2>
      <p class="det-pricex"><?php if ($m['harga_coret']): ?><s><?= rp((int) $m['harga_coret']) ?></s> <?php endif; ?><b><?= rp((int) $m['harga']) ?></b><?php if (!empty($m['diskon_persen'])): ?> <em>Diskon <?= (int) $m['diskon_persen'] ?>%</em><?php endif; ?></p>
      <p class="det-desc"><?= e($m['deskripsi']) ?></p>
    </section>

    <form id="detForm" data-id="<?= $id ?>" data-base="<?= (int) $m['harga'] ?>" data-line="<?= e($edit ? $lid : '') ?>" data-back="<?= e($backUrl) ?>" onsubmit="return false">
      <section class="app-card sec">
        <div class="sec-head"><div><h2><?= e($o['req']['title']) ?></h2><small><?= e($o['req']['sub']) ?></small></div></div>
        <?php foreach ($o['req']['items'] as $i => $it): ?>
          <label class="opt">
            <input type="radio" name="r" value="<?= $i ?>" data-p="<?= (int) $it[2] ?>" <?= (int) $saved['r'] === $i ? 'checked' : '' ?>>
            <span class="opt-mark"></span>
            <span class="opt-t"><b><?= e($it[0]) ?></b><small><?= e($it[1]) ?></small></span>
            <?php if ($it[2]): ?><em>+<?= rp((int) $it[2]) ?></em><?php endif; ?>
          </label>
        <?php endforeach; ?>
      </section>

      <?php if ($o['add']): ?>
      <section class="app-card sec">
        <div class="sec-head"><div><h2>Tambahan / Add-ons</h2><small>Bisa pilih lebih dari satu</small></div><span class="pill pill--soft">Opsional</span></div>
        <?php foreach ($o['add'] as $i => $it): ?>
          <label class="opt opt--check">
            <input type="checkbox" name="a" value="<?= $i ?>" data-p="<?= (int) $it[2] ?>" <?= in_array($i, $saved['a'], true) ? 'checked' : '' ?>>
            <span class="opt-mark"><i data-ico="tick"></i></span>
            <span class="opt-t"><b><?= e($it[0]) ?></b><small><?= e($it[1]) ?></small></span>
            <em>+<?= rp((int) $it[2]) ?></em>
          </label>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>

      <section class="app-card sec">
        <div class="sec-head"><h2><i data-ico="note"></i> Notes</h2><span id="noteCount" hidden>0/100</span></div>
        <textarea id="note" maxlength="100" rows="1" placeholder="Contoh: tidak pedas"><?= e($saved['note']) ?></textarea>
      </section>
    </form>
  </main>

  <div class="action-bar">
    <div class="action-row">
      <?php if (!$edit): ?>
        <div class="stepper" id="qtyBox">
          <button type="button" id="qMinus" aria-label="Kurangi porsi" disabled><i data-ico="minus"></i></button>
          <span id="qVal">1</span>
          <button type="button" class="plus" id="qPlus" aria-label="Tambah porsi"><i data-ico="plus"></i></button>
        </div>
      <?php endif; ?>
      <button type="button" class="btn-main" id="btnSave"><span><?= $edit ? 'Simpan Perubahan' : 'Selesai' ?></span><b id="btnTotal"><?= rp((int) $m['harga']) ?></b></button>
    </div>
  </div>
