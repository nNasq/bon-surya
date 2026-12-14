(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const mmss = ms => { const s = Math.max(0, Math.floor(ms / 1000)); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };
  const csrf = document.querySelector('meta[name="csrf-token"]').content;

  const init = JSON.parse($('#plData').textContent);
  const URL_ = init.url;
  let tables = [], antar = [], alerts = [], sum = {};
  let sel = null, busy = false;

  const LABEL = { kosong: 'Kosong', terisi: 'Terisi', makan: 'Makan', antar: 'Siap diantar', bantuan: 'Minta bantuan', terlambat: 'Terlambat' };
  const timed = s => s === 'antar' || s === 'bantuan' || s === 'terlambat';
  const byNo = no => tables.find(t => t.no === no);

  function load(d) {
    const now = Date.now();
    const stamp = a => Object.assign(a, { since: now - a.detik * 1000 });
    tables = d.tables.map(stamp); antar = d.antar.map(stamp); alerts = d.alerts.map(stamp); sum = d.sum;
    if (!sel || !byNo(sel)) sel = tables.length ? tables[0].no : null;
  }

  async function call(url, body) {
    const res = await fetch(url, {
      method: body ? 'POST' : 'GET', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: body ? JSON.stringify(body) : undefined
    });
    const d = await res.json().catch(() => ({ ok: false, error: 'Respon server tidak valid' }));
    if (!d.ok) throw new Error(d.error || 'Gagal');
    return d;
  }
  async function act(url, body, okMsg) {
    if (busy) return;
    busy = true;
    try { const d = await call(url, body); load(d); renderAll(); if (okMsg) toast(okMsg); }
    catch (err) { toast(err.message); }
    busy = false;
  }

  function tickClock() {
    $('#plClock').textContent = new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hour12: false });
  }

  function renderStats() {
    const c = { kosong: 0, terisi: 0, antar: 0, bantuan: 0 };
    tables.forEach(t => { c[['terisi', 'makan', 'terlambat'].includes(t.status) ? 'terisi' : t.status]++; });
    $('#cKosong').textContent = c.kosong; $('#cTerisi').textContent = c.terisi;
    $('#cAntar').textContent = c.antar; $('#cBantuan').textContent = c.bantuan;
    $('#hAntar').textContent = antar.length;
    $('#shiftList').innerHTML = [['Panggilan ditangani', sum.ditangani], ['Pesanan diantar', sum.diantar], ['Rata-rata waktu antar', mmss(sum.rataDetik * 1000) + ' mnt']]
      .map(([k, v]) => '<div><dt>' + k + '</dt><dd>' + v + '</dd></div>').join('');
    $('#sBantuan').textContent = sum.bantuan;
  }

  /* Meja berstatus 'antar' tampil "Sedang diantar" bila semua pesanan siapnya sudah dibawa pelayan */
  function labelMeja(t) {
    if (t.status !== 'antar') return LABEL[t.status];
    const a = antar.filter(x => x.no === t.no);
    return a.length && a.every(x => x.diantar) ? 'Sedang diantar' : LABEL.antar;
  }

  function renderFloor() {
    let area = null;
    $('#floor').innerHTML = tables.map(t => {
      const judul = t.area !== area ? '<h3 class="pl-area">' + esc(t.area || 'Lainnya') + '</h3>' : '';
      area = t.area;
      const sub = timed(t.status) ? '<span data-since="' + t.since + '">' + mmss(Date.now() - t.since) + '</span>' : '<span>' + t.kursi + ' kursi</span>';
      return judul + '<button class="pl-t s-' + t.status + (t.no === sel ? ' is-sel' : '') + '" data-no="' + esc(t.no) + '"><b>Meja ' + esc(t.no) + '</b><strong>' + labelMeja(t) + '</strong>' + sub + '<small class="pl-kd">' + esc(t.kode) + '</small></button>';
    }).join('');
  }

  function renderAlerts() {
    $('#alerts').innerHTML = alerts.map(a => a.jenis === 'bantuan'
      ? '<div class="pl-al"><div><b>Meja ' + esc(a.no) + ' memanggil pelayan</b><small>Menunggu <span data-since="' + a.since + '">' + mmss(Date.now() - a.since) + '</span></small></div><button data-id="' + a.id + '">Terima</button></div>'
      : '<div class="pl-al is-bill"><div><b>Meja ' + esc(a.no) + ' minta bill</b><small>' + esc(a.ket) + ' · teruskan ke kasir</small></div><button data-id="' + a.id + '">Sudah Ditangani</button></div>').join('');
  }

  function renderAntar() {
    $('#antarNone').hidden = antar.length > 0;
    $('#antarList').innerHTML = antar.map(a => '<article class="pl-a"><div class="pl-a-h"><span><b>Meja ' + esc(a.no) + '</b><small>#' + esc(a.ref) + '</small></span><time data-since="' + a.since + '">' + mmss(Date.now() - a.since) + '</time></div>' +
      '<div class="pl-a-b"><ul>' + a.items.map(i => '<li>' + i[0] + '× ' + esc(i[1]) + '</li>').join('') + '</ul>' +
      '<div class="pl-a-btns"><button data-act="mulai" data-ref="' + esc(a.ref) + '"' + (a.diantar ? ' disabled' : '') + '>' + (a.diantar ? 'Sedang Diantar…' : 'Antar Sekarang') + '</button>' +
      '<button class="is-done" data-act="selesai" data-ref="' + esc(a.ref) + '"' + (a.diantar ? '' : ' disabled') + '>Sudah Sampai</button></div></div></article>').join('');
  }

  function renderMeja() {
    const t = byNo(sel);
    if (!t) { $('#oTitle').textContent = 'Pilih meja'; return; }
    $('#oTitle').textContent = 'Meja ' + t.no;
    $('#oKodeNo').textContent = 'MEJA ' + t.no + ' · KODE';
    $('#oKodeVal').textContent = t.kode;
    const sudah = t.manual === 'kosong';
    $('#oKode').disabled = sudah;
    $('#oKode').classList.toggle('is-done', sudah);
    $('#oKodeAksi').textContent = sudah ? 'Meja sudah kosong' : 'Tekan untuk tandai kosong';
    $('#oMeta').textContent = t.kursi + ' kursi · ' + LABEL[t.status] + (t.nama ? ' · ' + t.nama : '');
    document.querySelectorAll('#oStatus button').forEach(b => b.classList.toggle('is-on', b.dataset.s === t.manual));
    const siap = antar.filter(a => a.no === t.no);
    $('#oOrders').innerHTML = siap.length ? '<b>Siap diantar ke meja ini:</b><br>' + siap.map(a => '#' + esc(a.ref) + ' — ' + a.items.map(i => i[0] + '× ' + esc(i[1])).join(', ')).join('<br>') : '';
  }

  function renderAll() { renderStats(); renderFloor(); renderAlerts(); renderAntar(); renderMeja(); }

  function tick() {
    document.querySelectorAll('[data-since]').forEach(el => { el.textContent = mmss(Date.now() - +el.dataset.since); });
    tickClock();
  }

  $('#floor').addEventListener('click', e => {
    const b = e.target.closest('.pl-t'); if (!b) return;
    sel = b.dataset.no; renderFloor(); renderMeja();
  });
  $('#oStatus').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b || !sel) return;
    if (byNo(sel).manual === b.dataset.s) return;
    act(URL_.status, { meja: sel, status: b.dataset.s }, 'Status Meja ' + sel + ' diubah');
  });
  /* Satu tekan pada kode meja = tandai meja kosong */
  $('#oKode').addEventListener('click', () => {
    const t = byNo(sel);
    if (!t || t.manual === 'kosong') return;
    act(URL_.status, { meja: t.no, status: 'kosong' }, 'Meja ' + t.no + ' ditandai kosong');
  });
  $('#antarList').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b || b.disabled) return;
    if (b.dataset.act === 'mulai') act(URL_.mulai, { ref: b.dataset.ref }, 'Pesanan #' + b.dataset.ref + ' sedang diantar ke meja');
    else act(URL_.antar, { ref: b.dataset.ref }, 'Pesanan #' + b.dataset.ref + ' sudah sampai di meja');
  });
  $('#alerts').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    act(URL_.panggilan, { id: +b.dataset.id }, 'Panggilan ditangani');
  });

  load(init);
  renderAll(); tick();
  setInterval(tick, 1000);
  /* Auto-refresh: pesanan siap dari dapur & panggilan pelanggan muncul sendiri + bunyi & notifikasi */
  const kunciAntar = new Set(antar.map(a => a.ref)), kunciAlert = new Set(alerts.map(a => a.id));
  Live.start({
    every: 3000,
    skip: () => busy,
    run: async signal => {
      const res = await fetch(URL_.data, { cache: 'no-store', signal, headers: { 'Accept': 'application/json' } });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal');
      if (busy) return;
      load(d); renderAll();
      const siap = antar.filter(a => !kunciAntar.has(a.ref));
      const panggil = alerts.filter(a => !kunciAlert.has(a.id));
      antar.forEach(a => kunciAntar.add(a.ref)); alerts.forEach(a => kunciAlert.add(a.id));
      if (siap.length || panggil.length) {
        Live.beep();
        toast([].concat(
          siap.map(a => 'Meja ' + a.no + ': pesanan siap diantar'),
          panggil.map(a => 'Meja ' + a.no + (a.jenis === 'bantuan' ? ' memanggil pelayan' : ' minta bill'))
        ).join(' | '), 6000);
      }
    }
  });
})();