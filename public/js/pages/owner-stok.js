(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
  const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
  const toast = m => window.toast && window.toast(m);

  async function kirim(url, body) {
    const res = await fetch(url, {
      method: 'POST', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(body)
    });
    const d = await res.json().catch(() => ({ ok: false, error: 'Respon server tidak valid' }));
    if (!d.ok) throw new Error(d.error || 'Gagal menyimpan');
    return d;
  }

  /* ================= Manajemen Persediaan ================= */
  const psRows = $('#psRows');
  if (psRows) {
    const D = JSON.parse($('#psData').textContent);
    const items = D.items;
    const LABEL = { ok: 'Aman', low: 'Menipis', out: 'Habis' };
    const statusOf = m => (m.stok <= 0 ? 'out' : m.stok <= m.min ? 'low' : 'ok');
    let fs = 'all', q = new URLSearchParams(location.search).get('q') || '', cur = null, mode = 'tambah', saving = false;
    $('#psSearch').value = q;
    q = q.toLowerCase();

    const hidden = m => !m.tampil;
    const match = m => (fs === 'all' || (fs === 'hidden' ? hidden(m) : m.status === fs)) && (!q || m.nama.toLowerCase().includes(q));

    function counts() {
      const c = { all: items.length, ok: 0, low: 0, out: 0, hidden: 0 };
      items.forEach(m => { c[m.status]++; if (hidden(m)) c.hidden++; });
      $$('[data-n]').forEach(el => { el.textContent = c[el.dataset.n]; });
    }

    function render() {
      const rows = items.filter(match);
      psRows.innerHTML = rows.map(m =>
        '<div class="os-tr is-' + m.status + (hidden(m) ? ' is-hid' : '') + '" data-id="' + m.id + '">' +
          '<div class="ps-nm"><b>' + esc(m.nama) + '</b><small>' + esc(m.kategori) + (m.terakhir ? ' · diubah ' + esc(m.terakhir) : '') + '</small></div>' +
          '<div class="ps-qty"><b>' + m.stok + '</b><small>' + (m.dilacak ? 'porsi' : 'tidak dilacak') + '</small></div>' +
          '<div class="os-min"><input type="number" min="0" max="' + D.maks + '" step="1" inputmode="numeric" value="' + m.min + '" data-min aria-label="Stok minimum ' + esc(m.nama) + '"><small>porsi</small></div>' +
          '<span class="ps-st st-' + m.status + '">' + LABEL[m.status] + '</span>' +
          '<label class="ps-sw" title="' + (m.tampil ? 'Sembunyikan dari pelanggan' : 'Tampilkan ke pelanggan') + '"><span class="switch"><input type="checkbox" data-tampil' + (m.tampil ? ' checked' : '') + '><span></span></span>' +
            '<em>' + (m.tampil ? (m.stok <= 0 ? 'Aktif, tapi habis' : 'Tampil') : 'Disembunyikan') + '</em></label>' +
          '<div class="ps-act"><button data-m="tambah">+ Tambah</button><button data-m="kurangi"' + (m.stok > 0 ? '' : ' disabled') + '>− Kurangi</button><button data-m="set">Sesuaikan</button></div>' +
        '</div>').join('');
      $('#psNone').hidden = rows.length > 0;
    }
    const refresh = () => { counts(); render(); };
    const byId = id => items.find(x => x.id === id);

    $('#psSearch').addEventListener('input', e => { q = e.target.value.trim().toLowerCase(); render(); });
    $('#psFilter').addEventListener('click', e => {
      const b = e.target.closest('[data-s]'); if (!b) return;
      fs = b.dataset.s;
      $$('#psFilter .pill-f').forEach(x => x.classList.toggle('is-on', x === b));
      render();
    });

    /* tampil / sembunyi */
    psRows.addEventListener('change', async e => {
      const sw = e.target.closest('[data-tampil]');
      if (sw) {
        const m = byId(+sw.closest('.os-tr').dataset.id);
        try {
          const d = await kirim(D.api.tampil, { id: m.id, tampil: sw.checked });
          m.tampil = d.menu.tampil;
          toast(m.nama + (m.tampil ? ' ditampilkan ke pelanggan' : ' disembunyikan dari pelanggan'));
        } catch (err) { toast(err.message); }
        refresh();
        return;
      }

      /* stok minimum */
      const mi = e.target.closest('[data-min]');
      if (mi) {
        const m = byId(+mi.closest('.os-tr').dataset.id);
        const v = parseInt(mi.value, 10);
        if (isNaN(v) || v < 0 || v > D.maks) { toast('Stok minimum harus antara 0 dan ' + D.maks); mi.value = m.min; return; }
        if (v === m.min) return;
        mi.disabled = true;
        try {
          const d = await kirim(D.api.minimum, { id: m.id, min: v });
          m.min = d.menu.min; m.status = d.menu.status;
          toast(m.nama + ': stok minimum ' + m.min + ' porsi tersimpan');
        } catch (err) { toast(err.message); }
        refresh();
      }
    });
    psRows.addEventListener('keydown', e => {
      if (e.key === 'Enter' && e.target.matches('[data-min]')) { e.preventDefault(); e.target.blur(); }   /* blur memicu 'change' bila nilainya berubah */
    });

    /* ---- modal penyesuaian stok ---- */
    const dlg = bootstrap.Modal.getOrCreateInstance($('#dlgStok'));
    const QL = { tambah: 'Jumlah ditambah (porsi)', kurangi: 'Jumlah dikurangi (porsi)', set: 'Stok baru (porsi)' };

    function setMode(m) {
      mode = m;
      $$('#sMode button').forEach(b => b.classList.toggle('is-on', b.dataset.m === m));
      $('#sQtyL').textContent = QL[m];
      $('#sQty').min = m === 'set' ? 0 : 1;
      $('#sAlasan').innerHTML = '<option value="">— pilih alasan —</option>' + D.alasan[m].map(a => '<option value="' + a[0] + '">' + esc(a[1]) + '</option>').join('');
      calc(); catWajib();
    }
    function nilai() { return parseInt($('#sQty').value, 10); }
    function calc() {
      const n = nilai(), s = cur ? cur.stok : 0;
      let after = null;
      if (!isNaN(n)) after = mode === 'tambah' ? s + n : mode === 'kurangi' ? s - n : n;
      $('#sAfter').textContent = after === null ? '' : (after < 0 ? 'Melebihi stok yang ada' : 'Stok menjadi ' + after + ' porsi');
      $('#sAfter').classList.toggle('is-bad', after !== null && (after < 0 || after > D.maks));
    }
    function catWajib() { $('#sCatWajib').textContent = $('#sAlasan').value === 'lainnya' ? '(wajib)' : ''; }
    function open(m, md) {
      cur = m;
      $('#sTitle').textContent = m.nama;
      $('#sCur').textContent = 'Stok saat ini: ' + m.stok + ' porsi' + (m.dilacak ? '' : ' (belum dilacak)') + ' · minimum ' + m.min;
      $('#sQty').value = md === 'set' ? m.stok : '';
      $('#sCatatan').value = '';
      $('#sErr').hidden = true;
      setMode(md);
      dlg.show();
      $('#dlgStok').addEventListener('shown.bs.modal', () => $('#sQty').focus(), { once: true });
    }

    psRows.addEventListener('click', e => {
      const b = e.target.closest('.ps-act button'); if (!b || b.disabled) return;
      open(byId(+b.closest('.os-tr').dataset.id), b.dataset.m);
    });
    $('#sMode').addEventListener('click', e => { const b = e.target.closest('button'); if (b) setMode(b.dataset.m); });
    $('#sQty').addEventListener('input', calc);
    $('#sAlasan').addEventListener('change', catWajib);

    $('#frmStok').addEventListener('submit', async e => {
      e.preventDefault();
      if (saving || !cur) return;
      const err = $('#sErr'); err.hidden = true;
      const n = nilai(), alasan = $('#sAlasan').value, cat = $('#sCatatan').value.trim();
      const bad = isNaN(n) ? 'Isi jumlah' : !alasan ? 'Pilih alasan perubahan stok' : alasan === 'lainnya' && !cat ? 'Catatan wajib diisi bila alasan "Lainnya"' : null;
      if (bad) { err.textContent = bad; err.hidden = false; return; }
      saving = true;
      const btn = $('#frmStok button[type="submit"]'); btn.disabled = true;
      try {
        const d = await kirim(D.api.ubah, { id: cur.id, mode, qty: n, alasan, catatan: cat });
        Object.assign(cur, { stok: d.menu.stok, status: d.menu.status, dilacak: true, terakhir: new Date().toLocaleString('id-ID', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false }).replace(',', '') });
        dlg.hide();
        toast(cur.nama + ': stok ' + cur.stok + ' porsi tersimpan');
        refresh();
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
      saving = false; btn.disabled = false;
    });

    refresh();
  }

  /* ================= Varian & Add-ons ================= */
  const vrList = $('#vrList');
  if (vrList) {
    const D = JSON.parse($('#vrData').textContent);
    let fs = 'all', q = '', gForm = null, oForm = null, busy = false;
    const rp = n => n > 0 ? '+ Rp ' + Math.round(n).toLocaleString('id-ID') : 'Tanpa biaya';
    const KIND = { varian: 'Varian · pilih 1', addon: 'Add-on · boleh lebih dari 1' };
    const mGrup = bootstrap.Modal.getOrCreateInstance($('#dlgGrup'));
    const mOpsi = bootstrap.Modal.getOrCreateInstance($('#dlgOpsi'));

    const findMenu = id => D.menus.find(m => m.id === id);
    const findGrup = id => { for (const m of D.menus) for (const g of m.groups) if (g.id === id) return [m, g]; return [null, null]; };
    const findOpsi = id => { for (const m of D.menus) for (const g of m.groups) for (const o of g.opsi) if (o.id === id) return [m, g, o]; return [null, null, null]; };

    function ringkas() {
      let n = 0, off = 0;
      D.menus.forEach(m => m.groups.forEach(g => g.opsi.forEach(o => { n++; if (!o.tersedia) off++; })));
      $('#vrOff').textContent = off; $('#vrAll').textContent = n;
    }

    function render() {
      let shown = 0;
      const filtered = fs !== 'all' || q !== '';
      vrList.innerHTML = D.menus.map(m => {
        const menuHit = !q || m.nama.toLowerCase().includes(q);
        const groups = m.groups.map(g => {
          if (fs === 'varian' && g.jenis !== 'varian') return null;
          if (fs === 'addon' && g.jenis !== 'addon') return null;
          const opsi = g.opsi.filter(o => (fs !== 'off' || !o.tersedia) && (menuHit || o.nama.toLowerCase().includes(q) || g.nama.toLowerCase().includes(q)));
          if (!opsi.length && (fs === 'off' || (q && !menuHit && !g.nama.toLowerCase().includes(q)))) return null;
          return { g, opsi };
        }).filter(Boolean);
        if (!groups.length && (fs !== 'all' || !menuHit)) return '';
        shown++;
        return '<article class="vr-card os-card" data-mid="' + m.id + '"><header><h2>' + esc(m.nama) + '</h2><small>' + esc(m.kategori) + '</small>' +
          '<button class="os-btn" data-act="grup-baru">+ Grup</button></header>' +
          (groups.length ? '' : '<p class="vr-sub">Belum ada varian atau add-on untuk menu ini.</p>') +
          groups.map(({ g, opsi }) => '<div class="vr-grp" data-gid="' + g.id + '"><h3>' + esc(g.nama) + ' <span class="vr-kind k-' + g.jenis + '">' + KIND[g.jenis] + '</span>' +
            '<span class="os-gact"><button class="os-btn" data-act="opsi-baru">+ Pilihan</button><button class="os-btn" data-act="grup-ubah">Ubah</button><button class="os-btn os-btn--del" data-act="grup-hapus">Hapus</button></span></h3>' +
            (g.sub ? '<p class="vr-sub">' + esc(g.sub) + '</p>' : '') +
            (opsi.length ? '<ul class="vr-opts">' + opsi.map(o => '<li class="' + (o.tersedia ? '' : 'is-off') + '" data-id="' + o.id + '"><div class="vr-on"><b>' + esc(o.nama) + '</b>' +
              (o.desk ? '<small>' + esc(o.desk) + '</small>' : '') + '</div><span class="vr-pr">' + rp(o.harga) + '</span>' +
              '<label class="ps-sw"><span class="switch"><input type="checkbox"' + (o.tersedia ? ' checked' : '') + '><span></span></span><em>' + (o.tersedia ? 'Tersedia' : 'Nonaktif') + '</em></label>' +
              '<span class="os-oact"><button class="os-btn" data-act="opsi-ubah">Ubah</button><button class="os-btn os-btn--del" data-act="opsi-hapus">Hapus</button></span></li>').join('') + '</ul>'
              : '<p class="vr-sub">Grup ini belum punya pilihan.</p>')
            + '</div>').join('') +
          '</article>';
      }).join('');
      $('#vrNone').hidden = shown > 0;
      ringkas();
    }

    function terapkan(d) { D.menus = d.menus; render(); }

    $('#vrSearch').addEventListener('input', e => { q = e.target.value.trim().toLowerCase(); render(); });
    $('#vrFilter').addEventListener('click', e => {
      const b = e.target.closest('[data-s]'); if (!b) return;
      fs = b.dataset.s;
      $$('#vrFilter .pill-f').forEach(x => x.classList.toggle('is-on', x === b));
      render();
    });

    /* aktif / nonaktif */
    vrList.addEventListener('change', async e => {
      const cb = e.target; if (cb.type !== 'checkbox' || busy) return;
      const id = +cb.closest('li').dataset.id;
      const [, , o] = findOpsi(id);
      busy = true;
      try {
        const d = await kirim(D.api.ubah, { id, tersedia: cb.checked });
        terapkan(d);
        toast((o ? o.nama : 'Pilihan') + (cb.checked ? ' tersedia lagi' : ' dinonaktifkan'));
      } catch (err) { toast(err.message); render(); }
      busy = false;
    });

    /* tombol aksi */
    vrList.addEventListener('click', async e => {
      const b = e.target.closest('[data-act]'); if (!b || busy) return;
      const act = b.dataset.act;
      const card = b.closest('[data-mid]');
      const mid = card ? +card.dataset.mid : 0;
      const grp = b.closest('[data-gid]');
      const gid = grp ? +grp.dataset.gid : 0;
      const li = b.closest('li[data-id]');

      if (act === 'grup-baru') {
        gForm = { id: null, menu_id: mid };
        $('#gTitle').textContent = 'Grup Baru';
        $('#gMenu').textContent = 'Menu: ' + findMenu(mid).nama;
        $('#gNama').value = ''; $('#gSub').value = ''; $('#gJenis').value = 'varian';
        $('#gErr').hidden = true; mGrup.show();
        $('#dlgGrup').addEventListener('shown.bs.modal', () => $('#gNama').focus(), { once: true });
      } else if (act === 'grup-ubah') {
        const [m, g] = findGrup(gid);
        gForm = { id: g.id, menu_id: m.id };
        $('#gTitle').textContent = 'Ubah Grup';
        $('#gMenu').textContent = 'Menu: ' + m.nama;
        $('#gNama').value = g.nama; $('#gSub').value = g.sub; $('#gJenis').value = g.jenis;
        $('#gErr').hidden = true; mGrup.show();
      } else if (act === 'grup-hapus') {
        const [m, g] = findGrup(gid);
        if (!window.confirm('Hapus grup "' + g.nama + '" beserta ' + g.opsi.length + ' pilihannya dari ' + m.nama + '?\n\nGrup dipindahkan ke Arsip (di bagian bawah halaman), bukan dihapus permanen, dan masih bisa dipulihkan.')) return;
        busy = true;
        try { await kirim(D.api.grupHapus, { id: g.id }); location.reload(); return; } catch (err) { toast(err.message); }   // muat ulang agar daftar Arsip ikut terbarui
        busy = false;
      } else if (act === 'opsi-baru') {
        const [m, g] = findGrup(gid);
        oForm = { id: null, group_id: g.id };
        $('#oTitle').textContent = g.jenis === 'varian' ? 'Varian Baru' : 'Add-on Baru';
        $('#oGrup').textContent = m.nama + ' · ' + g.nama;
        $('#oNama').value = ''; $('#oDesk').value = ''; $('#oHarga').value = 0;
        $('#oErr').hidden = true; mOpsi.show();
        $('#dlgOpsi').addEventListener('shown.bs.modal', () => $('#oNama').focus(), { once: true });
      } else if (act === 'opsi-ubah') {
        const [m, g, o] = findOpsi(+li.dataset.id);
        oForm = { id: o.id, group_id: g.id };
        $('#oTitle').textContent = 'Ubah ' + (g.jenis === 'varian' ? 'Varian' : 'Add-on');
        $('#oGrup').textContent = m.nama + ' · ' + g.nama;
        $('#oNama').value = o.nama; $('#oDesk').value = o.desk; $('#oHarga').value = o.harga;
        $('#oErr').hidden = true; mOpsi.show();
      } else if (act === 'opsi-hapus') {
        const [, , o] = findOpsi(+li.dataset.id);
        if (!window.confirm('Hapus pilihan "' + o.nama + '"?\n\nPilihan dipindahkan ke Arsip (di bagian bawah halaman), bukan dihapus permanen, dan masih bisa dipulihkan.')) return;
        busy = true;
        try { await kirim(D.api.opsiHapus, { id: o.id }); location.reload(); return; } catch (err) { toast(err.message); }   // muat ulang agar daftar Arsip ikut terbarui
        busy = false;
      }
    });

    /* simpan grup */
    $('#frmGrup').addEventListener('submit', async e => {
      e.preventDefault();
      if (busy || !gForm) return;
      const err = $('#gErr'); err.hidden = true;
      const nama = $('#gNama').value.trim();
      if (!nama) { err.textContent = 'Nama grup wajib diisi'; err.hidden = false; return; }
      busy = true;
      try {
        terapkan(await kirim(D.api.grup, { id: gForm.id, menu_id: gForm.menu_id, nama, sub: $('#gSub').value.trim(), jenis: $('#gJenis').value }));
        mGrup.hide(); toast('Grup "' + nama + '" tersimpan');
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
      busy = false;
    });

    /* simpan pilihan */
    $('#frmOpsi').addEventListener('submit', async e => {
      e.preventDefault();
      if (busy || !oForm) return;
      const err = $('#oErr'); err.hidden = true;
      const nama = $('#oNama').value.trim(), harga = parseInt($('#oHarga').value, 10);
      if (!nama) { err.textContent = 'Nama wajib diisi'; err.hidden = false; return; }
      if (isNaN(harga) || harga < 0 || harga > D.maksHarga) { err.textContent = 'Harga tambahan harus antara Rp 0 dan Rp ' + D.maksHarga.toLocaleString('id-ID'); err.hidden = false; return; }
      busy = true;
      try {
        terapkan(await kirim(D.api.opsi, { id: oForm.id, group_id: oForm.group_id, nama, desk: $('#oDesk').value.trim(), harga }));
        mOpsi.hide(); toast('"' + nama + '" tersimpan');
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
      busy = false;
    });

    render();
  }
})();
