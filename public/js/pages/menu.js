(function () {

  window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });

  const list = document.getElementById('menuList');
  const cartBar = document.getElementById('cartBar');
  const searchEl = document.getElementById('searchInput');
  const chipsEl = document.getElementById('chips');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;

  function ctrl(qty, url) {
    return qty > 0
      ? '<div class="qty"><button data-act="dec" aria-label="Hapus porsi terakhir">' + ico('minus') + '</button>' +
        '<span>' + qty + '</span><a class="plus" href="' + url + '" aria-label="Tambah porsi dan racik">' + ico('plus') + '</a></div>'
      : '<a class="app-btn app-btn--accent btn-add" href="' + url + '">' + ico('plus') + ' Tambah</a>';
  }

  function updateCart(d) {
    const mejaText = document.getElementById('cartText').textContent.split('•')[1] || '';
    cartBar.hidden = d.items === 0;
    document.getElementById('cartCount').textContent = d.items;
    document.getElementById('cartText').textContent = d.items + ' Item •' + mejaText;
    document.getElementById('cartTotal').textContent = d.totalFmt;
  }

  list.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b || b.disabled) return;
    const card = b.closest('.menu-item');
    b.disabled = true;
    try {
      const res = await fetch(API_CART, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ id: +card.dataset.id, action: 'dec' })
      });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal');
      const bc = card.querySelector('.buy-ctrl');
      bc.innerHTML = ctrl(d.qty, bc.dataset.add);
      updateCart(d);
      toast('Porsi terakhir dihapus');
    } catch (err) {
      alert('Keranjang gagal diperbarui: ' + err.message);
      b.disabled = false;
    }
  });

  /* Filter gabungan: kategori + pencarian. Chip pertama (Best Seller) menampilkan menu favorit. */
  const emptyEl = document.getElementById('menuEmpty');
  let kat = '__best';

  function terapkan() {
    const q = searchEl.value.trim().toLowerCase();
    const aktif = chipsEl.querySelector('.chip.is-active');
    let n = 0;
    list.querySelectorAll('.menu-item').forEach(c => {
      const okKat = kat === '__all' ? true : kat === '__best' ? c.dataset.fav === '1' : c.dataset.kat === kat;
      const okCari = !q || c.dataset.name.includes(q);
      const show = okKat && okCari;
      c.hidden = !show; if (show) n++;
    });
    document.getElementById('listTitle').textContent = aktif ? aktif.dataset.label : 'Menu';
    document.getElementById('menuCount').textContent = n + ' pilihan';
    emptyEl.hidden = n > 0;
    list.hidden = n === 0;
    if (n === 0) {
      document.getElementById('menuEmptyText').textContent = q
        ? 'Tidak ada hasil untuk "' + searchEl.value.trim() + '" di kategori ini.'
        : 'Belum ada menu di kategori ini.';
    }
  }

  searchEl.addEventListener('input', terapkan);

  chipsEl.addEventListener('click', e => {
    const b = e.target.closest('.chip'); if (!b) return;
    chipsEl.querySelectorAll('.chip').forEach(c => c.classList.toggle('is-active', c === b));
    kat = b.dataset.kat;
    terapkan();
    b.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
  });

  document.getElementById('btnResetFilter').addEventListener('click', () => {
    searchEl.value = '';
    const first = chipsEl.querySelector('.chip[data-kat="__all"]') || chipsEl.querySelector('.chip');
    chipsEl.querySelectorAll('.chip').forEach(c => c.classList.toggle('is-active', c === first));
    kat = first.dataset.kat;
    first.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
    terapkan();
  });

  terapkan();
})();
