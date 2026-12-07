(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
  const esc = t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  const rows = $('#bnRows');
  if (!rows) return;

  const D = JSON.parse($('#bnData').textContent);
  let items = D.items;
  let editing = null, saving = false, ikon = D.ikon[0], tema = 'merah';

  const LABEL = { tayang: 'TAYANG', terjadwal: 'TERJADWAL', nonaktif: 'NONAKTIF', kedaluwarsa: 'BERAKHIR' };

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

  const fmtTgl = v => new Date(v).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':');

  /* Pratinjau memakai markup & kelas yang sama dengan halaman customer */
  function kartu(b) {
    const top = (b.tag || b.note)
      ? '<div class="promo-top">' + (b.tag ? '<span class="promo-tag">' + esc(b.tag) + '</span>' : '') + (b.note ? '<span>' + esc(b.note) + '</span>' : '') + '</div>' : '';
    return '<article class="promo promo--' + esc(b.tema) + '">' + top +
      '<h2>' + esc(b.judul || 'Judul banner') + '</h2>' +
      (b.deskripsi ? '<p>' + esc(b.deskripsi) + '</p>' : '') +
      '<i class="promo-art" aria-hidden="true">' + ico(b.ikon) + '</i></article>';
  }

  function stats() {
    const n = s => items.filter(b => b.status === s).length;
    $('#bnStTayang').textContent = n('tayang');
    $('#bnStJadwal').textContent = n('terjadwal');
    $('#bnStOff').textContent = n('nonaktif') + n('kedaluwarsa');
    $('#bnStTotal').textContent = items.length;
  }

  function render() {
    $('#bnNone').hidden = items.length > 0;
    rows.innerHTML = items.map((b, i) => {
      const periode = (b.mulai || b.selesai)
        ? (b.mulai ? 'Mulai ' + fmtTgl(b.mulai) : '') + (b.mulai && b.selesai ? '<br>' : '') + (b.selesai ? 'Sampai ' + fmtTgl(b.selesai) : '')
        : 'Tayang tanpa batas waktu';
      const ro = D.boleh ? '' : ' data-ro';
      return '<article class="bn-row' + (b.status === 'tayang' ? '' : ' is-off') + '" data-id="' + b.id + '">' +
        '<div class="bn-order">' +
          (D.boleh ? '<button class="up" data-act="naik" aria-label="Naikkan urutan"' + (i === 0 ? ' disabled' : '') + '>' + ico('chevron') + '</button>' : '') +
          '<b>' + (i + 1) + '</b>' +
          (D.boleh ? '<button class="down" data-act="turun" aria-label="Turunkan urutan"' + (i === items.length - 1 ? ' disabled' : '') + '>' + ico('chevron') + '</button>' : '') +
        '</div>' +
        '<div class="bn-prev">' + kartu(b) + '</div>' +
        '<div class="bn-meta"><span class="bn-st bn-st--' + b.status + '">' + LABEL[b.status] + '</span><small>' + periode + '</small></div>' +
        '<div class="bn-act">' +
          '<label class="switch" title="Aktif / nonaktif"' + ro + '><input type="checkbox" data-act="toggle"' + (b.aktif ? ' checked' : '') + (D.boleh ? '' : ' disabled') + '><span></span></label>' +
          (D.boleh ? '<button class="bn-ic" data-act="edit" aria-label="Ubah banner ' + (i + 1) + '">' + ico('edit') + '</button>' +
                     '<button class="bn-ic del" data-act="del" aria-label="Hapus banner ' + (i + 1) + '">' + ico('trash') + '</button>' : '') +
        '</div></article>';
    }).join('');
    stats();
  }

  function pageErr(t) { const b = $('#bnErr'); b.textContent = t || ''; b.hidden = !t; if (t) b.scrollIntoView({ block: 'center', behavior: 'smooth' }); }

  /* ---------- aksi di daftar ---------- */
  rows.addEventListener('change', async e => {
    const t = e.target.closest('[data-act="toggle"]'); if (!t) return;
    const id = +t.closest('.bn-row').dataset.id;
    pageErr('');
    try { items = (await kirim(D.api.aktif, { id, aktif: t.checked })).items; }
    catch (err) { t.checked = !t.checked; pageErr(err.message); }
    render();
  });

  rows.addEventListener('click', async e => {
    const btn = e.target.closest('button[data-act]'); if (!btn) return;
    const b = items.find(x => x.id === +btn.closest('.bn-row').dataset.id); if (!b) return;
    const act = btn.dataset.act;
    pageErr('');
    if (act === 'edit') return openForm(b);
    if (act === 'naik' || act === 'turun') {
      try { items = (await kirim(D.api.geser, { id: b.id, arah: act })).items; }
      catch (err) { pageErr(err.message); }
      return render();
    }
    if (act === 'del') {
      if (!window.confirm('Hapus banner “' + b.judul + '”?\n\nBanner dipindahkan ke Arsip (di bagian bawah halaman), bukan dihapus permanen, dan masih bisa dipulihkan.')) return;
      try { await kirim(D.api.hapus, { id: b.id }); location.reload(); return; }   // muat ulang agar daftar Arsip ikut terbarui
      catch (err) { pageErr(err.message); }
      render();
    }
  });

  /* ---------- form tambah / ubah ---------- */
  const dlg = bootstrap.Modal.getOrCreateInstance($('#dlgBanner'));
  const F = { judul: $('#fJudul'), tag: $('#fTag'), note: $('#fNote'), desk: $('#fDesk'), mulai: $('#fMulai'), selesai: $('#fSelesai'), aktif: $('#fAktif') };

  $('#fIkon').innerHTML = D.ikon.map(k => '<button type="button" role="radio" data-k="' + k + '" aria-label="Ikon ' + k + '">' + ico(k) + '</button>').join('');
  $('#fTema').innerHTML = Object.entries(D.tema).map(([k, l]) => '<button type="button" role="radio" data-k="' + k + '"><i class="bn-sw-' + k + '"></i>' + esc(l) + '</button>').join('');

  function pilih() {
    $$('#fIkon button').forEach(b => { const on = b.dataset.k === ikon; b.classList.toggle('is-on', on); b.setAttribute('aria-checked', on); });
    $$('#fTema button').forEach(b => { const on = b.dataset.k === tema; b.classList.toggle('is-on', on); b.setAttribute('aria-checked', on); });
  }
  function pratinjau() {
    $('#bnLive').innerHTML = kartu({ judul: F.judul.value.trim(), tag: F.tag.value.trim(), note: F.note.value.trim(), deskripsi: F.desk.value.trim(), ikon, tema });
  }
  $('#fIkon').addEventListener('click', e => { const b = e.target.closest('button'); if (b) { ikon = b.dataset.k; pilih(); pratinjau(); } });
  $('#fTema').addEventListener('click', e => { const b = e.target.closest('button'); if (b) { tema = b.dataset.k; pilih(); pratinjau(); } });
  [F.judul, F.tag, F.note, F.desk].forEach(el => el.addEventListener('input', pratinjau));

  function formErr(t) { const b = $('#bnFormErr'); b.textContent = t || ''; b.hidden = !t; }

  function openForm(b) {
    editing = b || null;
    $('#bnTitle').textContent = b ? 'Ubah Banner' : 'Tambah Banner';
    F.judul.value = b ? b.judul : '';
    F.tag.value = b ? b.tag : '';
    F.note.value = b ? b.note : '';
    F.desk.value = b ? b.deskripsi : '';
    F.mulai.value = b ? b.mulai : '';
    F.selesai.value = b ? b.selesai : '';
    F.aktif.checked = b ? b.aktif : true;
    ikon = b ? b.ikon : D.ikon[0];
    tema = b ? b.tema : 'merah';
    pilih(); pratinjau(); formErr('');
    dlg.show();
  }
  const add = $('#bnAdd');
  if (add) add.addEventListener('click', () => {
    if (items.length >= D.maks) { pageErr('Maksimal ' + D.maks + ' banner. Hapus (arsipkan) banner lama yang sudah tidak dipakai.'); return; }
    openForm(null);
  });

  $('#frmBanner').addEventListener('submit', async e => {
    e.preventDefault();
    if (saving) return;
    formErr('');
    if (!F.judul.value.trim()) { formErr('Judul banner wajib diisi'); F.judul.focus(); return; }
    const body = {
      id: editing ? editing.id : 0, judul: F.judul.value.trim(), tag: F.tag.value.trim(), note: F.note.value.trim(),
      deskripsi: F.desk.value.trim(), ikon, tema, mulai: F.mulai.value, selesai: F.selesai.value, aktif: F.aktif.checked
    };
    saving = true; $('#bnSave').disabled = true;
    try {
      items = (await kirim(D.api.simpan, body)).items;
      dlg.hide(); render();
      toast('Banner tersimpan');
    } catch (err) { formErr(err.message); }
    saving = false; $('#bnSave').disabled = false;
  });

  render();
})();
