(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const esc = t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const rp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  const box = $('#lyCards');
  if (!box) return;                                   // tabel loyalty belum ada: halaman hanya menampilkan petunjuk

  const D = JSON.parse($('#lyData').textContent);
  let items = D.items, aturan = D.aturan;
  let filter = 'all', q = '', editing = null, detailId = null, busy = false;

  const fmtTgl = v => v ? new Date(v).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':') : '';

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
  function pageErr(t) { const b = $('#lyErr'); b.textContent = t || ''; b.hidden = !t; if (t) b.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  function setErr(sel, t) { const b = $(sel); b.textContent = t || ''; b.hidden = !t; }

  const milestone = n => aturan.find(a => a.stamp === n);

  /* ---------- lingkaran stamp seperti kartu fisik ---------- */
  function stampHtml(stamp, lg) {
    let h = '<div class="ly-stamps' + (lg ? ' ly-stamps--lg' : '') + '" role="img" aria-label="' + stamp + ' dari ' + D.maks + ' stamp">';
    for (let i = 1; i <= D.maks; i++) {
      const ms = milestone(i), on = i <= stamp;
      const isi = ms ? ico('gift') : (on ? ico('check') : i);
      h += '<span class="ly-st' + (on ? ' is-on' : '') + (ms ? ' is-ms' : '') + '"' + (ms ? ' title="' + esc(ms.nama) + '"' : '') + '>' + isi + (ms ? '<em>' + i + '</em>' : '') + '</span>';
    }
    return h + '</div>';
  }

  function progTeks(k) {
    const penuh = k.stamp >= D.maks;
    let t = '<b>' + k.stamp + ' / ' + D.maks + ' stamp</b> · kartu ke-' + k.siklus;
    if (penuh) return t + ' · <b>kartu penuh</b>, stamp berikutnya memulai kartu baru';
    const next = aturan.find(a => a.stamp > k.stamp);
    return t + (next ? ' · ' + (next.stamp - k.stamp) + ' stamp lagi: ' + esc(next.nama) : '');
  }

  /* ---------- statistik & aturan ---------- */
  function stats() {
    $('#lyStAktif').textContent = items.filter(k => k.aktif).length;
    $('#lyStTotal').textContent = items.length;
    $('#lyStStamp').textContent = items.reduce((n, k) => n + k.totalStamp, 0);
    $('#lyStWait').textContent = items.reduce((n, k) => n + k.menunggu.length, 0);
    $('#lyStDone').textContent = items.reduce((n, k) => n + k.diklaim, 0);
  }
  function renderRules() {
    $('#lyRuleList').innerHTML = aturan.map(a =>
      '<li><span class="ly-ms">' + ico('gift') + '</span><div><b>Stamp ke-' + a.stamp + '</b><small>' + esc(a.nama) + '</small></div></li>').join('');
  }

  /* ---------- daftar kartu ---------- */
  const match = k => {
    const okF = filter === 'all' || (filter === 'reward' && k.menunggu.length > 0) || (filter === 'aktif' && k.aktif) || (filter === 'nonaktif' && !k.aktif);
    return okF && (!q || (k.kode + ' ' + k.nama + ' ' + k.hp).toLowerCase().includes(q));
  };

  function render() {
    const list = items.filter(match);
    $('#lyNone').hidden = list.length > 0;
    box.innerHTML = list.map(k => {
      const rw = k.menunggu.map(r =>
        '<div class="ly-rw" data-rw="' + r.id + '">' + ico('gift') + '<span>' + esc(r.nama) + '<small>Stamp ke-' + r.stamp + ' · kartu ke-' + r.siklus + '</small></span>' +
        (D.boleh ? '<button type="button" class="ly-btn-sm" data-act="klaim">Berikan</button>' : '') + '</div>').join('');
      return '<article class="ly-card' + (k.menunggu.length ? ' has-reward' : '') + (k.aktif ? '' : ' is-off') + '" data-id="' + k.id + '">' +
        '<div class="ly-top"><div><span class="ly-code">' + esc(k.kode) + '</span>' +
          '<span class="ly-who">' + (k.nama ? esc(k.nama) : '<em>Tanpa nama</em>') + (k.hp ? '<small>' + esc(k.hp) + '</small>' : '') + '</span></div>' +
          '<span class="ly-badge' + (k.aktif ? '' : ' off') + '">' + (k.aktif ? 'AKTIF' : 'NONAKTIF') + '</span></div>' +
        stampHtml(k.stamp, false) +
        '<p class="ly-prog">' + progTeks(k) + '</p>' +
        (rw ? '<div class="ly-rw-list">' + rw + '</div>' : '') +
        '<div class="ly-foot"><span>' + (k.terakhir ? 'Stamp terakhir ' + fmtTgl(k.terakhir) : 'Belum ada stamp') + ' · total ' + k.totalStamp + ' stamp</span>' +
          '<div class="vc-act"><button type="button" class="vc-ic" data-act="detail" aria-label="Detail ' + esc(k.kode) + '" title="Detail & riwayat">' + ico('receipt') + '</button>' +
          (D.boleh ? '<button type="button" class="vc-ic" data-act="edit" aria-label="Ubah ' + esc(k.kode) + '" title="Ubah data kartu">' + ico('edit') + '</button>' : '') + '</div></div>' +
        '</article>';
    }).join('');
    stats();
  }

  async function klaim(rewardId, btn) {
    if (busy) return;
    busy = true; if (btn) btn.disabled = true;
    pageErr(''); setErr('#dtErr', '');
    try {
      items = (await kirim(D.api.klaim, { id: rewardId })).items;
      toast('Reward ditandai sudah diberikan');
    } catch (err) { pageErr(err.message); setErr('#dtErr', err.message); }
    busy = false;
    render();
    if (detailId) bukaDetail(detailId, true);
  }

  box.addEventListener('click', e => {
    const card = e.target.closest('.ly-card'); if (!card) return;
    const k = items.find(x => x.id === +card.dataset.id); if (!k) return;
    const b = e.target.closest('button[data-act]');
    if (b && b.dataset.act === 'klaim') return klaim(+b.closest('[data-rw]').dataset.rw, b);
    if (b && b.dataset.act === 'edit') return bukaForm(k);
    bukaDetail(k.id);                                    // klik di mana pun pada kartu = lihat detail
  });

  $('#lySearch').addEventListener('input', e => { q = e.target.value.trim().toLowerCase(); render(); });
  $('#lyFilter').addEventListener('click', e => {
    const b = e.target.closest('.pill-f'); if (!b) return;
    document.querySelectorAll('#lyFilter .pill-f').forEach(x => x.classList.toggle('is-on', x === b));
    filter = b.dataset.s; render();
  });

  /* ---------- detail kartu ---------- */
  const dlgDetail = bootstrap.Modal.getOrCreateInstance($('#dlgDetail'));
  $('#dlgDetail').addEventListener('hidden.bs.modal', () => { detailId = null; });

  async function bukaDetail(id, tanpaBuka) {
    const k = items.find(x => x.id === id); if (!k) return;
    detailId = id;
    $('#dtKode').textContent = k.kode;
    $('#dtNama').textContent = [k.nama, k.hp].filter(Boolean).join(' · ') || 'Tanpa nama';
    $('#dtStamps').innerHTML = stampHtml(k.stamp, true);
    $('#dtProg').innerHTML = progTeks(k);
    if (!tanpaBuka) {
      $('#dtReward').innerHTML = '<p class="ly-empty">Memuat…</p>';
      $('#dtHist').innerHTML = '';
      setErr('#dtErr', '');
      const st = $('#stPesanan'); if (st) st.value = '';
      dlgDetail.show();
    }
    try {
      const res = await fetch(D.api.detail + '/' + id, { cache: 'no-store' });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal memuat');
      if (detailId !== id) return;
      $('#dtReward').innerHTML = d.reward.length ? d.reward.map(r => r.status === 'available'
        ? '<div class="ly-rw" data-rw="' + r.id + '">' + ico('gift') + '<span>' + esc(r.nama) + '<small>Stamp ke-' + r.stamp + ' · kartu ke-' + r.siklus + ' · menunggu diberikan</small></span>' +
          (D.boleh ? '<button type="button" class="ly-btn-sm" data-act="klaim">Berikan</button>' : '') + '</div>'
        : '<div class="ly-rw done">' + ico('check') + '<span>' + esc(r.nama) + '<small>Sudah diberikan ' + fmtTgl(r.waktu) + (r.petugas ? ' oleh ' + esc(r.petugas) : '') + '</small></span></div>'
      ).join('') : '<p class="ly-empty">Belum ada reward. Reward pertama didapat di stamp ke-' + (aturan[0] ? aturan[0].stamp : 4) + '.</p>';
      $('#dtHist').innerHTML = d.stamp.length ? d.stamp.map(s =>
        '<div class="ly-hist-row"><span class="ly-hist-no">#' + s.no + '</span><div><b>Pesanan ' + esc(s.pesanan) + '</b><small>Meja ' + esc(s.meja) + ' · kartu ke-' + s.siklus + ' · ' + fmtTgl(s.waktu) + '</small></div><b>' + rp(s.total) + '</b></div>'
      ).join('') : '<p class="ly-empty">Belum ada stamp.</p>';
    } catch (err) { $('#dtReward').innerHTML = ''; setErr('#dtErr', err.message); }
  }

  $('#dtReward').addEventListener('click', e => {
    const b = e.target.closest('button[data-act="klaim"]'); if (!b) return;
    klaim(+b.closest('[data-rw]').dataset.rw, b);
  });

  const frmStamp = $('#frmStamp');
  if (frmStamp) frmStamp.addEventListener('submit', async e => {
    e.preventDefault();
    if (busy || !detailId) return;
    const kode = $('#stPesanan').value.trim();
    setErr('#dtErr', '');
    busy = true; $('#stBtn').disabled = true;
    try {
      const d = await kirim(D.api.stamp, { id: detailId, pesanan: kode });
      items = d.items; $('#stPesanan').value = '';
      toast(d.hasil || 'Stamp ditambahkan');
      render(); bukaDetail(detailId, true);
    } catch (err) { setErr('#dtErr', err.message); }
    busy = false; $('#stBtn').disabled = false;
  });
  const stIn = $('#stPesanan');
  if (stIn) stIn.addEventListener('input', () => { stIn.value = stIn.value.toUpperCase().replace(/[^A-Z0-9#]/g, ''); });

  /* ---------- buat / ubah kartu ---------- */
  const dlgKartu = bootstrap.Modal.getOrCreateInstance($('#dlgKartu'));
  function bukaForm(k) {
    editing = k || null;
    $('#kTitle').textContent = k ? 'Ubah Kartu ' + k.kode : 'Buat Kartu Baru';
    $('#kNama').value = k ? k.nama : '';
    $('#kHp').value = k ? k.hp : '';
    $('#kAktif').checked = k ? k.aktif : true;
    $('#kInfo').textContent = k ? 'Kode kartu tidak dapat diubah. Nonaktifkan kartu bila hilang; stamp tidak akan bertambah selama nonaktif.'
                                : 'Kode kartu dibuat otomatis (mis. BS-K7M2QX) setelah disimpan.';
    setErr('#kErr', '');
    dlgKartu.show();
  }
  const add = $('#lyAdd');
  if (add) add.addEventListener('click', () => bukaForm(null));
  $('#kHp').addEventListener('input', e => { e.target.value = e.target.value.replace(/[^0-9+]/g, ''); });

  $('#frmKartu').addEventListener('submit', async e => {
    e.preventDefault();
    if (busy) return;
    setErr('#kErr', '');
    busy = true; $('#kSave').disabled = true;
    try {
      const antar = items.map(k => k.id);
      items = (await kirim(D.api.simpan, { id: editing ? editing.id : 0, nama: $('#kNama').value.trim(), hp: $('#kHp').value, aktif: $('#kAktif').checked })).items;
      dlgKartu.hide(); render();
      const baru = items.find(k => !antar.includes(k.id));
      toast(editing ? 'Kartu ' + editing.kode + ' tersimpan' : 'Kartu baru dibuat: ' + (baru ? baru.kode : ''));
    } catch (err) { setErr('#kErr', err.message); }
    busy = false; $('#kSave').disabled = false;
  });

  /* ---------- ubah reward per stamp ---------- */
  const rEdit = $('#lyRuleEdit');
  if (rEdit) {
    const dlgAturan = bootstrap.Modal.getOrCreateInstance($('#dlgAturan'));
    rEdit.addEventListener('click', () => {
      $('#aFields').innerHTML = aturan.map(a =>
        '<label>Reward di stamp ke-' + a.stamp + '<input class="fld" data-m="' + a.stamp + '" maxlength="80" required value="' + esc(a.nama) + '"></label>').join('');
      setErr('#aErr', '');
      dlgAturan.show();
    });
    $('#frmAturan').addEventListener('submit', async e => {
      e.preventDefault();
      if (busy) return;
      const reward = {};
      document.querySelectorAll('#aFields input').forEach(i => { reward[i.dataset.m] = i.value.trim(); });
      setErr('#aErr', '');
      busy = true; $('#aSave').disabled = true;
      try {
        aturan = (await kirim(D.api.aturan, { reward })).aturan;
        dlgAturan.hide(); renderRules(); render();
        toast('Reward tersimpan');
      } catch (err) { setErr('#aErr', err.message); }
      busy = false; $('#aSave').disabled = false;
    });
  }

  renderRules();
  render();
})();
