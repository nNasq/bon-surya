(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
  const esc = t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const rp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  const rows = $('#vcRows');
  if (!rows) return;

  const D = JSON.parse($('#vcData').textContent);
  let items = D.items;
  let filter = 'all', q = '', editing = null, saving = false;

  const LABEL = { aktif: 'AKTIF', nonaktif: 'NONAKTIF', kedaluwarsa: 'KEDALUWARSA', habis: 'KUOTA HABIS', terjadwal: 'TERJADWAL' };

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

  const fmtTgl = v => {
    if (!v) return '';
    const d = new Date(v);
    return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':');
  };
  const nilaiTeks = v => v.tipe === 'percent' ? v.nilai + '%' : rp(v.nilai);
  const match = v => {
    const s = v.status;
    const okF = filter === 'all' || (filter === 'aktif' && s === 'aktif') || (filter === 'nonaktif' && s === 'nonaktif') ||
      (filter === 'selesai' && (s === 'habis' || s === 'kedaluwarsa'));
    return okF && (!q || (v.kode + ' ' + v.nama).toLowerCase().includes(q));
  };

  function stats() {
    $('#vcStAktif').textContent = items.filter(v => v.status === 'aktif').length;
    $('#vcStTotal').textContent = items.length;
    $('#vcStPakai').textContent = items.reduce((n, v) => n + v.dipakai, 0);
    $('#vcStPotong').textContent = rp(items.reduce((n, v) => n + v.potongan, 0));
  }

  function render() {
    const list = items.filter(match);
    $('#vcNone').hidden = list.length > 0;
    rows.innerHTML = list.map(v => {
      const pct = v.kuota ? Math.min(100, Math.round(v.dipakai / v.kuota * 100)) : 0;
      const periode = (v.mulai || v.selesai)
        ? (v.mulai ? 'Mulai ' + fmtTgl(v.mulai) : '') + (v.mulai && v.selesai ? '<br>' : '') + (v.selesai ? 'Sampai ' + fmtTgl(v.selesai) : '')
        : 'Tanpa batas waktu';
      const ro = D.boleh ? '' : ' data-ro';
      return '<article class="vc-row" data-id="' + v.id + '">' +
        '<div class="vc-code"><b>' + esc(v.kode) + '</b>' + (v.nama ? '<small>' + esc(v.nama) + '</small>' : '') + '</div>' +
        '<div class="vc-val"><b>' + (v.tipe === 'percent' ? 'Diskon ' + v.nilai + '%' : 'Potongan ' + rp(v.nilai)) + '</b>' +
          '<small>' + (v.tipe === 'percent' && v.maks ? 'Maks. ' + rp(v.maks) + ' · ' : '') + (v.min ? 'Min. belanja ' + rp(v.min) : 'Tanpa minimal belanja') + '</small></div>' +
        '<div class="vc-use"><b>' + v.dipakai + (v.kuota ? ' / ' + v.kuota : '') + ' dipakai</b>' +
          (v.kuota ? '<div class="vc-bar"><i style="width:' + pct + '%"></i></div>' : '<small>Kuota tanpa batas</small>') +
          '<small>Total potongan ' + rp(v.potongan) + '</small></div>' +
        '<div class="vc-per"><small>' + periode + '</small></div>' +
        '<span class="vc-st vc-st--' + v.status + '">' + LABEL[v.status] + '</span>' +
        '<div class="vc-act">' +
          '<label class="switch" title="Aktif / nonaktif"' + ro + '><input type="checkbox" data-act="toggle"' + (v.aktif ? ' checked' : '') + (D.boleh ? '' : ' disabled') + '><span></span></label>' +
          (D.boleh ? '<button class="vc-ic" data-act="edit" aria-label="Ubah ' + esc(v.kode) + '">' + ico('edit') + '</button>' +
                     '<button class="vc-ic del" data-act="del" aria-label="Hapus ' + esc(v.kode) + '">' + ico('trash') + '</button>' : '') +
        '</div></article>';
    }).join('');
    stats();
  }

  function pageErr(t) { const b = $('#vcErr'); b.textContent = t || ''; b.hidden = !t; if (t) b.scrollIntoView({ block: 'center', behavior: 'smooth' }); }

  /* ---------- aksi di daftar ---------- */
  rows.addEventListener('change', async e => {
    const t = e.target.closest('[data-act="toggle"]'); if (!t) return;
    const id = +t.closest('.vc-row').dataset.id;
    pageErr('');
    try { items = (await kirim(D.api.aktif, { id, aktif: t.checked })).items; }
    catch (err) { t.checked = !t.checked; pageErr(err.message); }
    render();
  });

  rows.addEventListener('click', async e => {
    const b = e.target.closest('button[data-act]'); if (!b) return;
    const v = items.find(x => x.id === +b.closest('.vc-row').dataset.id); if (!v) return;
    if (b.dataset.act === 'edit') return openForm(v);
    if (b.dataset.act === 'del') {
      if (!window.confirm('Hapus voucher ' + v.kode + '?\n\nVoucher dipindahkan ke Arsip (di bagian bawah halaman), bukan dihapus permanen, dan masih bisa dipulihkan.')) return;
      pageErr('');
      try { await kirim(D.api.hapus, { id: v.id }); location.reload(); return; }   // muat ulang agar daftar Arsip ikut terbarui
      catch (err) { pageErr(err.message); }
      render();
    }
  });

  $('#vcSearch').addEventListener('input', e => { q = e.target.value.trim().toLowerCase(); render(); });
  $('#vcFilter').addEventListener('click', e => {
    const b = e.target.closest('.pill-f'); if (!b) return;
    $$('.pill-f', $('#vcFilter')).forEach(x => x.classList.toggle('is-on', x === b));
    filter = b.dataset.s; render();
  });

  /* ---------- form tambah / ubah ---------- */
  const dlg = bootstrap.Modal.getOrCreateInstance($('#dlgVoucher'));
  const F = { kode: $('#fKode'), nama: $('#fNama'), tipe: $('#fTipe'), nilai: $('#fNilai'), maks: $('#fMaks'), min: $('#fMin'),
              kuota: $('#fKuota'), mulai: $('#fMulai'), selesai: $('#fSelesai'), aktif: $('#fAktif') };

  function syncTipe() {
    const pct = F.tipe.value === 'percent';
    $('#fNilaiL').textContent = pct ? 'Besar diskon (%)' : 'Nominal potongan (Rp)';
    F.nilai.max = pct ? 100 : 100000000;
    F.nilai.step = pct ? 1 : 500;
    $('#fMaksW').hidden = !pct;
  }
  F.tipe.addEventListener('change', syncTipe);
  F.kode.addEventListener('input', () => { F.kode.value = F.kode.value.toUpperCase().replace(/[^A-Z0-9_-]/g, ''); });

  function formErr(t) { const b = $('#vcFormErr'); b.textContent = t || ''; b.hidden = !t; }

  function openForm(v) {
    editing = v || null;
    $('#vcTitle').textContent = v ? 'Ubah Voucher' : 'Tambah Voucher';
    F.kode.value = v ? v.kode : '';
    F.nama.value = v ? v.nama : '';
    F.tipe.value = v ? v.tipe : 'percent';
    F.nilai.value = v ? v.nilai : '';
    F.maks.value = v && v.maks ? v.maks : '';
    F.min.value = v ? v.min : 0;
    F.kuota.value = v && v.kuota ? v.kuota : '';
    F.mulai.value = v ? v.mulai : '';
    F.selesai.value = v ? v.selesai : '';
    F.aktif.checked = v ? v.aktif : true;
    syncTipe(); formErr('');
    dlg.show();
  }
  const add = $('#vcAdd');
  if (add) add.addEventListener('click', () => openForm(null));

  $('#frmVoucher').addEventListener('submit', async e => {
    e.preventDefault();
    if (saving) return;
    formErr('');
    const body = {
      id: editing ? editing.id : 0, kode: F.kode.value.trim(), nama: F.nama.value.trim(), tipe: F.tipe.value,
      nilai: F.nilai.value, maks: F.maks.value, min: F.min.value || 0, kuota: F.kuota.value,
      mulai: F.mulai.value, selesai: F.selesai.value, aktif: F.aktif.checked
    };
    saving = true; $('#vcSave').disabled = true;
    try {
      items = (await kirim(D.api.simpan, body)).items;
      dlg.hide(); render();
      toast('Voucher ' + body.kode.toUpperCase() + ' tersimpan');
    } catch (err) { formErr(err.message); }
    saving = false; $('#vcSave').disabled = false;
  });

  render();
})();
