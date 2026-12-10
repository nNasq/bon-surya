(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
  const rp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const data = JSON.parse($('#ksData').textContent);
  const PAJAK = data.pajak;
  const BULAT = data.bulat || 100;
  const orders = data.orders;
  const shift = data.shift;
  let lunas = data.lunas;
  let cur = null, method = 'Tunai', splitVia = 'Tunai', splitN = 2, cash = 0;

  const KAT = { Tunai: 'Tunai', Debit: 'Non Tunai (Debit)', Online: 'Online' };
  let lastStruk = null;

  /* Cetak struk checker lewat iframe tersembunyi (tanpa pindah halaman / popup) */
  function cetakStruk(kode, pid) {
    lastStruk = [kode, pid];
    $('#btnReprint').disabled = false;
    const old = $('#strukFrame');
    if (old) old.remove();
    const f = document.createElement('iframe');
    f.id = 'strukFrame';
    f.setAttribute('aria-hidden', 'true');
    f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    f.src = data.struk + '/' + encodeURIComponent(kode) + '/' + pid + '?cetak=1';
    document.body.appendChild(f);
  }

  const STATUS = { siap: ['Siap dibayar', true], masak: ['', false], sebagian: ['Sebagian', false], debit: ['Debit · ke meja', false], qris: ['QRIS · menunggu', false] };

  const calc = o => {
    const sub = o.items.reduce((n, i) => n + i[0] * i[2], 0);
    const vch = o.voucher ? o.voucher.nominal : 0;
    const disc = Math.min(sub, vch + Math.round(sub * o.diskon / 100));      // voucher customer + diskon tambahan kasir
    const pb1 = Math.round((sub - disc) * PAJAK);
    const exact = sub - disc + pb1;
    const total = Math.round(exact / BULAT) * BULAT;          // sama dengan bulatkan() di server
    const bulat = total - exact;
    return { sub, disc, vch, pb1, bulat, total, sisa: total - o.dibayar, qty: o.items.reduce((n, i) => n + i[0], 0) };
  };
  const shareOf = o => {
    const c = calc(o);
    const left = (o.split ? o.split.n : splitN) - (o.split ? o.split.k : 0);
    return left <= 1 ? c.sisa : Math.min(c.sisa, Math.round(c.sisa / left / 100) * 100);
  };
  const due = () => (method === 'Split Bill' ? shareOf(cur) : calc(cur).sisa);
  const cashMode = () => method === 'Tunai' || (method === 'Split Bill' && splitVia === 'Tunai');

  function tickClock() {
    $('#ksClock').textContent = new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hour12: false });
  }
  tickClock();
  setInterval(tickClock, 15000);

  function renderStats() {
    const kas = Object.values(shift).reduce((a, b) => a + b, 0);
    $('#cBelum').textContent = orders.length;
    $('#qCount').textContent = orders.length;
    $('#cLunas').textContent = lunas;
    $('#cSplit').textContent = orders.filter(o => o.split).length;
    $('#cKas').textContent = 'Rp ' + String(+(kas / 1e6).toFixed(2)).replace('.', ',') + ' jt';
    $('#shiftList').innerHTML = Object.entries(shift).map(([k, v]) => '<div><dt>' + esc(KAT[k] || k) + '</dt><dd>' + rp(v) + '</dd></div>').join('');
    $('#shiftTotal').textContent = rp(kas);
  }

  function renderQueue() {
    $('#queue').innerHTML = orders.map(o => {
      const c = calc(o);
      const [label, ready] = STATUS[o.status];
      const info = '#' + o.id + ' · ' + c.qty + ' item · ' + (o.split ? 'Split Bill ' + o.split.k + '/' + o.split.n : o.tipe);
      return '<li><button class="ks-q t-' + o.tone + (cur && cur.id === o.id ? ' is-sel' : '') + '" data-id="' + o.id + '">' +
        '<span class="ks-q-h"><span>Meja ' + esc(o.meja) + '</span><span>' + rp(c.total) + '</span></span>' +
        '<span class="ks-q-b"><span>' + esc(info) + '</span><span class="ks-tag' + (ready ? ' is-ready' : '') + (o.debit ? ' is-debit' : '') + '">' + label + '</span></span></button></li>';
    }).join('');
  }

  function renderDetail() {
    const has = !!cur;
    $('#detailBody').hidden = !has;
    $('#detailActions').hidden = !has;
    $('#detailEmpty').hidden = has;
    $('#payCard').hidden = !has;
    if (!has) return;
    const c = calc(cur);
    $('#detailBody').innerHTML =
      '<h3>Meja ' + esc(cur.meja) + '</h3>' +
      '<p class="ks-meta">#' + esc(cur.id) + ' · ' + esc(cur.tipe) + ' · ' + esc(cur.pelanggan) + '</p>' +
      cur.items.map(i => '<div class="ks-line"><em>' + i[0] + '×</em><span>' + esc(i[1]) + (i[3] ? '<small>' + esc(i[3]) + '</small>' : '') + '</span><span>' + rp(i[0] * i[2]) + '</span></div>').join('') +
      '<div class="ks-sum"><p><span>Subtotal</span><span>' + rp(c.sub) + '</span></p>' +
      '<p><span>PB1 (' + Math.round(PAJAK * 100) + '%)</span><span>' + rp(c.pb1) + '</span></p>' +
      (cur.voucher ? '<p><span>Voucher ' + esc(cur.voucher.kode) + '</span><span>– ' + rp(c.vch) + '</span></p>' : '') +
      '<p><span>Diskon' + (cur.voucher ? ' kasir' : '') + (cur.diskon ? ' (' + cur.diskon + '%)' : '') + '</span><span>– ' + rp(c.disc - c.vch) + '</span></p>' +
      (c.bulat ? '<p><span>Pembulatan</span><span>' + (c.bulat > 0 ? '+ ' : '– ') + rp(Math.abs(c.bulat)) + '</span></p>' : '') +
      '<p class="ks-grand"><span>Total</span><b>' + rp(c.total) + '</b></p></div>' +
      loyaltyHtml(c);
  }

  /* ---------- Kartu loyalty ---------- */
  function loyaltyHtml(c) {
    const k = cur.loyalty, min = data.minLoyalty || 350000;
    if (!k) {
      return '<div class="ks-loy"><h4>Kartu Loyalty</h4><div class="ks-loy-in"><input class="ks-input" id="loyKode" maxlength="20" placeholder="Kode kartu, mis. BS-K7M2QX" autocomplete="off" aria-label="Kode kartu loyalty">' +
        '<button type="button" class="ks-btn-out" id="loyPasang">Pasang</button></div>' +
        '<p class="ks-loy-note">Stamp diberikan otomatis setelah lunas bila total ≥ ' + rp(min) + '.</p></div>';
    }
    let dots = '';
    for (let i = 1; i <= k.maks; i++) dots += '<span class="' + (i <= k.stamp ? 'on' : '') + '">' + (i <= k.stamp ? '★' : i) + '</span>';
    const ok = c.total >= min;
    return '<div class="ks-loy is-set"><h4>Kartu Loyalty</h4>' +
      '<div class="ks-loy-h"><div><b>' + esc(k.kode) + '</b><small>' + (k.nama ? esc(k.nama) + ' · ' : '') + k.stamp + '/' + k.maks + ' stamp</small></div>' +
      '<button type="button" class="ks-btn-out ks-loy-x" id="loyLepas">Lepas</button></div>' +
      '<div class="ks-loy-dots">' + dots + '</div>' +
      '<p class="ks-loy-note' + (ok ? ' ok' : '') + '">' + (ok ? 'Setelah lunas: +1 stamp' + (k.stamp < k.maks && k.berikut ? ' (stamp ke-' + k.berikut.stamp + ' = ' + esc(k.berikut.reward) + ')' : '')
                                                         : 'Total belum ' + rp(min) + ' (kurang ' + rp(min - c.total) + '), belum dapat stamp') + '</p>' +
      (k.reward.length ? '<p class="ks-loy-note ok">Reward menunggu: ' + k.reward.map(r => esc(r.nama)).join(', ') + ' — berikan lalu tandai di Admin › Loyalty Card.</p>' : '') + '</div>';
  }

  async function aturLoyalty(kartu) {
    if (!cur) return;
    try {
      const res = await fetch(data.loyalty, {
        method: 'POST', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ id: cur.id, kartu })
      });
      const r = await res.json().catch(() => ({ ok: false, error: 'Respon server tidak valid' }));
      if (!r.ok) throw new Error(r.error || 'Gagal');
      cur.loyalty = r.kartu;
      renderDetail();
      toast(r.kartu ? 'Kartu ' + r.kartu.kode + ' dipasang' : 'Kartu loyalty dilepas');
    } catch (err) { toast(err.message); }
  }

  $('#detailBody').addEventListener('click', e => {
    if (e.target.closest('#loyPasang')) {
      const v = $('#loyKode').value.trim();
      return v ? aturLoyalty(v) : toast('Isi kode kartu dulu');
    }
    if (e.target.closest('#loyLepas')) aturLoyalty('');
  });
  $('#detailBody').addEventListener('keydown', e => {
    if (e.key === 'Enter' && e.target.id === 'loyKode') { e.preventDefault(); $('#loyPasang').click(); }
  });
  $('#detailBody').addEventListener('input', e => {
    if (e.target.id === 'loyKode') e.target.value = e.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, '');
  });

  function quickAmounts(n) {
    const up = (v, s) => (Math.floor(v / s) + 1) * s;
    const out = [...new Set([up(n, 10000), up(n, 50000), up(n, 100000)])];
    while (out.length < 3) out.push(out[out.length - 1] + 50000);
    return out;
  }
  const fmtK = v => (v % 1000 === 0 ? v / 1000 + 'rb' : rp(v));

  function resetCash() {
    const d = due();
    cash = Math.ceil((d + 1) / 50000) * 50000;
    if (cash < d) cash = d;
  }

  function renderPay() {
    if (!cur) return;
    const c = calc(cur);
    const split = method === 'Split Bill';
    const d = due();
    $('#payTotal').textContent = rp(c.sisa);
    const paid = $('#payPaid');
    paid.hidden = !cur.dibayar;
    paid.textContent = cur.dibayar ? 'Sudah dibayar ' + rp(cur.dibayar) + ' dari ' + rp(c.total) : '';

    $$('#methods button').forEach(b => b.classList.toggle('is-on', b.dataset.m === method));
    $('#splitBox').hidden = !split;
    if (split) {
      const n = cur.split ? cur.split.n : splitN, k = cur.split ? cur.split.k : 0;
      $('#spN').textContent = n;
      $('#spMin').disabled = !!cur.split || n <= 2;
      $('#spPlus').disabled = !!cur.split || n >= 10;
      $('#spInfo').textContent = 'Bagian ' + (k + 1) + ' dari ' + n + ' orang';
      $('#spShare').textContent = rp(d);
      $$('#splitVia button').forEach(b => b.classList.toggle('is-on', b.dataset.v === splitVia));
    }

    const cm = cashMode();
    $('#cashBox').hidden = !cm;
    const note = $('#noteBox');
    note.hidden = cm;
    const via = split ? splitVia : method;
    if (via === 'Online') note.textContent = 'Pembayaran online (QRIS, e-wallet, atau transfer): pastikan dana sudah masuk, lalu tekan bayar.';
    else if (via === 'Debit') note.textContent = cur.debit
      ? 'Pelanggan Meja ' + cur.meja + ' memilih bayar Debit. Bawa mesin EDC ke meja (atau minta pelayan), gesek/tempel kartu, lalu tekan bayar setelah disetujui.'
      : 'Non tunai: gesek atau tempel kartu debit pada mesin EDC, lalu tekan bayar setelah disetujui.';

    if (cm) {
      $('#cash').value = rp(cash);
      const opts = [['Uang Pas', d], ...quickAmounts(d).map(v => [fmtK(v), v])];
      $('#quick').innerHTML = opts.map(([l, v]) => '<button data-v="' + v + '" class="' + (cash === v ? 'is-on' : '') + '">' + l + '</button>').join('');
      const ch = $('#change').parentElement;
      ch.classList.toggle('is-short', cash < d);
      $('#change').textContent = cash < d ? 'Kurang ' + rp(d - cash) : rp(cash - d);
      ch.firstElementChild.textContent = cash < d ? 'Uang Diterima' : 'Kembalian';
    }
  }

  function select(id) {
    cur = orders.find(o => o.id === id) || null;
    method = cur && cur.debit ? 'Debit' : 'Tunai';
    splitVia = 'Tunai';
    splitN = 2;
    if (cur) resetCash();
    renderQueue();
    renderDetail();
    renderPay();
  }

  $('#queue').addEventListener('click', e => {
    const b = e.target.closest('.ks-q');
    if (b) select(b.dataset.id);
  });

  $('#methods').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b || !cur) return;
    method = b.dataset.m;
    resetCash();
    renderPay();
  });
  $('#splitVia').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    splitVia = b.dataset.v;
    resetCash();
    renderPay();
  });
  const step = d => { splitN = Math.max(2, Math.min(10, splitN + d)); resetCash(); renderPay(); };
  $('#spMin').addEventListener('click', () => step(-1));
  $('#spPlus').addEventListener('click', () => step(1));

  $('#cash').addEventListener('input', e => {
    cash = parseInt(e.target.value.replace(/\D/g, ''), 10) || 0;
    renderPay();
    const i = $('#cash');
    i.setSelectionRange(i.value.length, i.value.length);
  });
  $('#quick').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    cash = +b.dataset.v;
    renderPay();
  });

  $('#btnEdit').addEventListener('click', () => toast('Edit pesanan belum tersedia'));

  const dlg = bootstrap.Modal.getOrCreateInstance($('#dlgDiskon'));
  $('#btnDiskon').addEventListener('click', () => {
    $('#dPct').value = cur.diskon;
    dlg.show();
  });
  $('#dPreset').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (b) $('#dPct').value = b.dataset.p;
  });
  $('#frmDiskon').addEventListener('submit', e => {
    e.preventDefault();
    if (!cur) return;
    cur.diskon = Math.max(0, Math.min(100, parseInt($('#dPct').value, 10) || 0));
    resetCash();
    renderQueue();
    renderDetail();
    renderPay();
    toast('Diskon ' + cur.diskon + '% diterapkan');
    dlg.hide();
  });

  let paying = false;
  $('#btnPay').addEventListener('click', async () => {
    if (!cur || paying) return;
    const o = cur, split = method === 'Split Bill', via = split ? splitVia : method, amt = due();
    if (cashMode() && cash < amt) { toast('Uang diterima kurang ' + rp(amt - cash)); return; }
    paying = true;
    let r;
    try {
      const res = await fetch(data.bayar, {
        method: 'POST', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ id: o.id, via, diskon: o.diskon, bagian: split ? amt : null, diterima: cashMode() ? cash : amt })
      });
      r = await res.json();
      if (!r.ok) throw new Error(r.error || 'Gagal');
    } catch (err) { toast('Pembayaran gagal: ' + err.message); paying = false; return; }
    paying = false;
    if (r.kode && r.pid) cetakStruk(r.kode, r.pid);

    const kembali = r.kembalian || 0;
    shift[via] += amt;
    o.dibayar += amt;
    if (split) {
      if (!o.split) o.split = { k: 0, n: splitN };
      o.split.k++;
    }
    if (r.lunas) {
      orders.splice(orders.indexOf(o), 1);
      lunas++;
      toast('Meja ' + o.meja + ' lunas' + (kembali ? ' · kembalian ' + rp(kembali) : '') + ' · struk dicetak' + (r.stamp ? ' · ' + r.stamp : ''), r.stamp ? 7000 : 0);
      renderStats();
      select(orders.length ? orders[0].id : null);
    } else {
      o.status = 'sebagian';
      o.tone = 'red';
      toast('Bagian ' + o.split.k + '/' + o.split.n + ' Meja ' + o.meja + ' lunas · struk dicetak');
      renderStats();
      method = 'Split Bill';
      resetCash();
      renderQueue();
      renderDetail();
      renderPay();
    }
  });

  $('#btnReprint').addEventListener('click', () => { if (lastStruk) cetakStruk(lastStruk[0], lastStruk[1]); });

  /* ---------- Notifikasi pembayaran Debit dari meja ---------- */
  function beep() {
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      const ac = new Ctx(), now = ac.currentTime;
      [880, 1175].forEach((f, i) => {
        const o = ac.createOscillator(), g = ac.createGain();
        o.type = 'sine'; o.frequency.value = f;
        g.gain.setValueAtTime(0.0001, now + i * 0.22);
        g.gain.exponentialRampToValueAtTime(0.25, now + i * 0.22 + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.22 + 0.2);
        o.connect(g); g.connect(ac.destination);
        o.start(now + i * 0.22); o.stop(now + i * 0.22 + 0.22);
      });
      setTimeout(() => ac.close(), 800);
    } catch (e) { /* browser memblokir audio sebelum ada interaksi: abaikan */ }
  }

  function renderDebitBox() {
    const box = $('#debitBox');
    if (!box) return;
    const list = orders.filter(o => o.debit);
    box.hidden = !list.length;
    box.innerHTML = list.length
      ? '<b>Debit menunggu — datangi meja:</b> ' + list.map(o => 'Meja ' + esc(o.meja) + ' (' + rp(calc(o).total) + ')').join(' · ')
      : '';
  }

  /* Kotak "QRIS berhasil" (5 menit terakhir) + notifikasi sekali per transaksi */
  const sudahNotif = new Set();
  function renderQris(list) {
    let box = $('#qrisBox');
    if (!box) {
      box = document.createElement('div');
      box.id = 'qrisBox';
      box.setAttribute('role', 'status');
      box.style.cssText = 'padding:8px 12px;margin:8px 0;border-radius:8px;background:#e6f6ea;color:#14532d';
      $('#queue').before(box);
    }
    box.hidden = !list.length;
    box.textContent = list.length ? 'QRIS berhasil: ' + list.map(q => 'Meja ' + q.meja + ' (' + rp(+q.amount) + ')').join(' · ') : '';
    const baru = list.filter(q => !sudahNotif.has(q.id));
    baru.forEach(q => sudahNotif.add(q.id));
    if (baru.length) { beep(); toast(baru.map(q => 'Meja ' + q.meja + ': pembayaran QRIS BERHASIL').join(' | '), 9000); }
  }

  /* Panel "Tracking QRIS": transaksi QRIS terbaru + statusnya (menunggu / berhasil / kedaluwarsa) */
  function renderQrisTrack(list) {
    let box = $('#qrisTrack');
    if (!box) {
      box = document.createElement('div');
      box.id = 'qrisTrack';
      box.style.cssText = 'padding:8px 12px;margin:8px 0;border-radius:8px;background:#f7f1ee;font-size:13px';
      $('#queue').before(box);
    }
    box.hidden = !list.length;
    const ikon = { paid: '✔', pending: '⏳', refund: '⚠' };
    box.innerHTML = '<b>Tracking QRIS</b>' + list.map(q =>
      '<div style="display:flex;justify-content:space-between;gap:8px;padding-top:3px"><span>' + (ikon[q.status] || '✖') + ' Meja ' + esc(q.meja) + ' · ' + esc(rp(+q.amount)) +
      '</span><span style="opacity:.75">' + esc(q.label) + ' · ' + esc(q.jam) + '</span></div>').join('');
  }

  let polling = false;
  async function segarkan() {
    if (polling || paying || document.hidden) return;
    polling = true;
    try {
      const res = await fetch(data.data, { cache: 'no-store', headers: { 'Accept': 'application/json' } });
      const d = await res.json();
      if (!d.ok) throw new Error('gagal');

      const baru = [];
      const ids = new Set(d.orders.map(o => o.id));
      let curHilang = false;

      /* Pesanan yang sudah lunas / dibatalkan di tempat lain (mis. dikonfirmasi pelayan atau pelanggan ganti metode) */
      for (let i = orders.length - 1; i >= 0; i--) {
        if (ids.has(orders[i].id)) continue;
        const o = orders[i];
        if (cur && cur.id === o.id) curHilang = true;
        if (o.debit) toast('Meja ' + o.meja + ': pembayaran debit sudah dikonfirmasi / dibatalkan');
        orders.splice(i, 1);
      }
      /* Perbarui yang ada (diskon yang sedang diatur kasir tidak ditimpa), tambah yang baru */
      d.orders.forEach(n => {
        const o = orders.find(x => x.id === n.id);
        if (o) Object.assign(o, n, { diskon: o.diskon });
        else { orders.push(n); if (n.debit) baru.push(n); }
      });
      orders.sort((a, b) => d.orders.findIndex(x => x.id === a.id) - d.orders.findIndex(x => x.id === b.id));
      Object.assign(shift, d.shift);
      lunas = d.lunas;

      renderStats();
      if (curHilang) select(orders.length ? orders[0].id : null);
      else renderQueue();
      renderDebitBox();
      renderQris(d.qrisLunas || []);
      renderQrisTrack(d.qrisTrack || []);

      if (baru.length) {
        beep();
        toast(baru.map(o => 'Meja ' + o.meja + ' memilih bayar DEBIT (' + rp(calc(o).total) + ') — bawa mesin EDC ke meja').join(' | '), 9000);
        if (!cur) select(baru[0].id);
      }
    } catch (err) { /* koneksi terputus sesaat: coba lagi pada putaran berikutnya */ }
    polling = false;
  }
  setInterval(segarkan, 5000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) segarkan(); });

  renderStats();
  renderDebitBox();
  select(orders.length ? orders[0].id : null);
})();
