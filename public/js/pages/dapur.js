(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const init = JSON.parse($('#dpData').textContent);
  const URL_ = init.url;
  let BATAS = init.batas * 1000;
  let orders = [];
  let stok = [], KRITIS = init.kritis || 5, stokFilter = 'all', stokQ = '';
  let busy = false;
  const LIST = { baru: '#listBaru', masak: '#listMasak', siap: '#listSiap' };
  const mmss = ms => {
    const s = Math.max(0, Math.floor(ms / 1000));
    return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  };
  const late = o => o.status === 'masak' && Date.now() - o.since >= BATAS;
  const sub = o => (o.status === 'siap' ? 'Menunggu pelayan' : late(o) ? 'Terlambat' : o.tipe);
  /* Dapur hanya memasak: kolom "siap" tidak punya tombol — pelayan yang mengantar */
  const BTN = { baru: ['dp-btn--go', 'Mulai Masak'], masak: ['dp-btn--ready', 'Tandai Siap'], siap: null };

  function load(d) {
    const now = Date.now();
    BATAS = d.batas * 1000;
    orders = d.orders.map(o => Object.assign(o, { since: now - o.detik * 1000 }));
    const r = $('#cRata'); if (r) r.textContent = d.rata + ' mnt';
    stok = d.stok || stok; KRITIS = d.kritis || KRITIS;
  }

  /* ---- Stok menu (sumber sama dengan Data Menu admin: pbl_menu.stock_qty) ---- */
  const stat = (n, min) => (n <= 0 ? 'out' : n <= (min == null ? KRITIS : min) ? 'low' : 'ok');
  const STAT_LABEL = { out: 'Habis', low: 'Kritis', ok: 'Tersedia' };

  function renderStok() {
    const warn = stok.filter(m => stat(m.stok, m.min) !== 'ok').length;
    const w = $('#cStokWarn'); w.hidden = !warn; w.textContent = warn;
    const box = $('#stokList');
    if (box.contains(document.activeElement)) return;      // jangan ganggu saat mengetik angka
    const rows = stok.filter(m => (stokFilter === 'all' || stat(m.stok, m.min) === stokFilter) && (!stokQ || m.nama.toLowerCase().includes(stokQ)));
    box.innerHTML = rows.length ? rows.map(m => {
      const s = stat(m.stok, m.min);
      return '<li class="dp-st is-' + s + '" data-id="' + m.id + '"><div class="dp-st-t"><b>' + esc(m.nama) + '</b><small>' + esc(m.kategori) + ' · <span class="dp-st-pill">' + STAT_LABEL[s] + '</span></small></div>' +
        '<div class="dp-st-c"><button data-d="-1" aria-label="Kurangi"' + (m.stok <= 0 ? ' disabled' : '') + '>−</button>' +
        '<input type="number" min="0" max="9999" value="' + m.stok + '" inputmode="numeric" aria-label="Stok ' + esc(m.nama) + '">' +
        '<button data-d="1" aria-label="Tambah">+</button>' +
        '<button class="dp-st-out" data-zero="1"' + (m.stok <= 0 ? ' disabled' : '') + '>Habis</button></div></li>';
    }).join('') : '<li class="dp-st-none">Tidak ada menu yang cocok.</li>';
  }

  async function ubahStok(id, body, nama) {
    try {
      const d = await call(URL_.stok, Object.assign({ id }, body));
      load(d); renderStok(); render();
      toast(d.menu.nama + ': stok ' + d.menu.stok + (d.menu.stok <= 0 ? ' · habis, disembunyikan dari pelanggan' : ''));
    } catch (err) { toast(err.message); renderStok(); }
  }

  $('#stokList').addEventListener('click', e => {
    const li = e.target.closest('.dp-st'); if (!li) return;
    const id = +li.dataset.id;
    const b = e.target.closest('button'); if (!b || b.disabled) return;
    if (b.dataset.zero) ubahStok(id, { stok: 0 });
    else if (b.dataset.d) ubahStok(id, { delta: +b.dataset.d });
  });
  $('#stokList').addEventListener('change', e => {
    const li = e.target.closest('.dp-st'); if (!li || e.target.type !== 'number') return;
    ubahStok(+li.dataset.id, { stok: Math.max(0, parseInt(e.target.value, 10) || 0) });
  });
  $('#stokSearch').addEventListener('input', e => { stokQ = e.target.value.trim().toLowerCase(); renderStok(); });
  $('#stokFilter').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    stokFilter = b.dataset.f;
    document.querySelectorAll('#stokFilter button').forEach(x => x.classList.toggle('is-on', x === b));
    renderStok();
  });

  function card(o) {
    const b = BTN[o.status];
    return '<article class="dp-card t-' + o.status + (late(o) ? ' is-late' : '') + '" data-id="' + esc(o.id) + '">' +
      '<header class="dp-card-h"><div><h3>Meja ' + esc(o.meja) + '</h3><p>#' + esc(o.id) + ' · <span class="sub">' + esc(sub(o)) + '</span></p></div>' +
      '<time>' + mmss(Date.now() - o.since) + '</time></header>' +
      '<div class="dp-card-b"><ul class="dp-items">' + o.items.map(i => '<li><em>' + i[0] + '×</em><span>' + esc(i[1]) +
        (i[2] ? '<small class="dp-opt">' + esc(i[2]) + '</small>' : '') +
        (i[3] ? '<small class="dp-note-i">Catatan: ' + esc(i[3]) + '</small>' : '') +
        (i[4] !== null && i[4] !== undefined ? '<small class="dp-low">' + (i[4] <= 0 ? 'Stok habis' : 'Sisa stok ' + i[4]) + '</small>' : '') + '</span></li>').join('') + '</ul>' +
      (b ? '<button class="dp-btn ' + b[0] + '">' + b[1] + '</button>' : '') + '</div></article>';
  }

  function render() {
    const n = {};
    for (const k in LIST) {
      const rows = orders.filter(o => o.status === k);
      n[k] = rows.length;
      $(LIST[k]).innerHTML = rows.map(card).join('');
      const em = document.querySelector('[data-empty="' + k + '"]');
      if (em) em.hidden = rows.length > 0;
    }
    $('#cBaru').textContent = $('#hBaru').textContent = n.baru;
    $('#cMasak').textContent = $('#hMasak').textContent = n.masak;
    $('#cSiap').textContent = $('#hSiap').textContent = n.siap;
  }

  function tick() {
    document.querySelectorAll('.dp-card').forEach(el => {
      const o = orders.find(x => x.id === el.dataset.id);
      if (!o) return;
      $('time', el).textContent = mmss(Date.now() - o.since);
      const l = late(o);
      if (l !== el.classList.contains('is-late')) { el.classList.toggle('is-late', l); $('.sub', el).textContent = sub(o); }
    });
    $('#dpClock').textContent = new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hour12: false });
  }

  async function call(url, body) {
    const res = await fetch(url, {
      method: body ? 'POST' : 'GET', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: body ? JSON.stringify(body) : undefined
    });
    const d = await res.json().catch(() => ({ ok: false, error: 'Server membalas HTTP ' + res.status + ' (bukan JSON) — cek log PHP' }));
    if (!d.ok) throw new Error(d.error || 'Gagal');
    return d;
  }

  document.addEventListener('click', async e => {
    const b = e.target.closest('.dp-btn');
    if (!b || busy) return;
    const o = orders.find(x => x.id === b.closest('.dp-card').dataset.id);
    if (!o) return;
    busy = true; b.disabled = true;
    try {
      const was = o.status, meja = o.meja;
      load(await call(URL_.maju, { id: o.id })); render(); renderStok();
      toast(was === 'baru' ? 'Meja ' + meja + ' mulai dimasak' : 'Meja ' + meja + ' siap · diteruskan ke pelayan');
    } catch (err) { toast(err.message); b.disabled = false; }
    busy = false;
  });

  load(init); render(); renderStok(); tick();
  setInterval(tick, 1000);

  /* Auto-refresh: pesanan baru dari pelanggan muncul sendiri + bunyi & notifikasi */
  const dikenal = new Set(orders.map(o => o.id));
  Live.start({
    every: 3000,
    skip: () => busy,
    run: async signal => {
      const res = await fetch(URL_.data, { cache: 'no-store', signal, headers: { 'Accept': 'application/json' } });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal');
      if (busy) return;
      load(d); render(); renderStok();
      const baru = orders.filter(o => !dikenal.has(o.id));
      orders.forEach(o => dikenal.add(o.id));
      if (baru.length) {
        Live.beep();
        toast('Pesanan baru: ' + baru.map(o => 'Meja ' + o.meja).join(', '), 6000);
      }
    }
  });
})();