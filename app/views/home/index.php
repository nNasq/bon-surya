  <main class="app">
    <?php partial('templates/customer_top'); ?>

    <div class="table-bar">
      <span class="tb-ico"><i data-ico="table"></i></span><span>Meja <?= e($meja) ?> <?= e(meja_area()) ?></span>
    </div>

    <label class="search">
      <i data-ico="search"></i>
      <input id="searchInput" type="search" placeholder="Cari kopi, makanan, snack...">
    </label>

    <?php if ($banners): partial('home/_banner', ['banners' => $banners]); endif; ?>

    <nav class="chips" id="chips" aria-label="Kategori">
      <?php foreach ($kategori as $i => $k): ?>
        <?php $kunci = $i === 0 ? '__best' : ($i === 1 ? '__all' : strtolower($k)); ?>
        <button type="button" class="chip<?= $i === 0 ? ' is-active' : '' ?>" data-kat="<?= e($kunci) ?>" data-label="<?= e($k) ?>"><?= $i === 0 ? '<i data-ico="star"></i>' : ($i === 1 ? '<i data-ico="utensils"></i>' : '') ?><?= e($k) ?></button>
      <?php endforeach; ?>
    </nav>

    <div class="section-head">
      <h2 id="listTitle">Best Seller</h2>
      <small id="menuCount"></small>
    </div>

    <section class="menu-list" id="menuList">
      <?php foreach ($menu as $m): partial('home/_card', ['m' => $m]); endforeach; ?>
    </section>

    <div class="menu-empty" id="menuEmpty" hidden>
      <i data-ico="search"></i>
      <b>Menu tidak ditemukan</b>
      <p id="menuEmptyText">Coba kata kunci lain atau pilih kategori berbeda.</p>
      <button type="button" class="app-btn app-btn--soft" id="btnResetFilter">Lihat Semua Menu</button>
    </div>
  </main>

  <a class="cart-bar" id="cartBar" href="<?= e(url('cart')) ?>" <?= $cart['items'] === 0 ? 'hidden' : '' ?>>
    <span class="cart-ico"><i data-ico="basket"></i><span class="cart-count" id="cartCount"><?= $cart['items'] ?></span></span>
    <span class="cart-info"><span id="cartText"><?= $cart['items'] ?> Item • Meja <?= e($meja) ?></span><b id="cartTotal"><?= rp($cart['subtotal']) ?></b></span>
    <span class="app-btn app-btn--accent">Lihat Pesanan <i data-ico="arrow"></i></span>
  </a>

  <?php partial('templates/bottom_nav', ['active' => $active]); ?>
