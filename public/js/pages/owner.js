(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const rp = n => 'Rp ' + n.toLocaleString('id-ID');
  const toast = m => window.toast && window.toast(m);

  const tabs = $('#owTabs');
  if (tabs) {
    tabs.addEventListener('click', e => {
      const b = e.target.closest('[data-tab]');
      if (!b) return;
      $$('button', tabs).forEach(x => {
        const on = x === b;
        x.classList.toggle('is-on', on);
        x.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      $$('[data-panel]').forEach(p => { p.hidden = p.dataset.panel !== b.dataset.tab; });
    });
  }

  const board = $('.ow-board');
  if (board) {
    const t0 = Date.now();
    const mmss = s => String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    setInterval(() => {
      const d = Math.floor((Date.now() - t0) / 1000);
      $$('time[data-detik]', board).forEach(el => { el.textContent = mmss(Number(el.dataset.detik) + d); });
    }, 1000);
    board.addEventListener('click', e => {
      const b = e.target.closest('.ow-kbtn');
      if (b) toast(b.dataset.act + ' (mode pantau owner)');
    });
  }

  const dataEl = $('#owLaporan');
  if (dataEl) {
    const D = JSON.parse(dataEl.textContent);
    const SUB = { hari: 'Aktivitas volume omset 7 hari terakhir', minggu: 'Aktivitas volume omset 7 hari terakhir', bulan: 'Omset per minggu bulan berjalan (juta rupiah)', tahun: 'Omset per bulan tahun berjalan (miliar rupiah)' };
    const UNIT = { hari: 'jt', minggu: 'jt', bulan: 'jt', tahun: 'M' };
    let key = 'hari';

    function draw(k) {
      const d = D[k];
      key = k;
      const cb = $('#owCetak');
      if (cb) cb.href = cb.dataset.base + '?r=' + k;
      $('#rOmzet').textContent = rp(d.omzet);
      $('#rNaik').textContent = d.naik;
      $('#rTrx').textContent = d.trx.toLocaleString('id-ID');
      $('#rRata').textContent = d.rata;
      $('#rChartSub').textContent = SUB[k];
      const max = Math.max.apply(null, d.bars.concat([1]));
      $('#rBars').innerHTML = d.bars.map((v, i) => {
        const top = i === d.bars.length - 1;
        return '<div class="ow-bar' + (top ? ' is-top' : '') + '">' + (top ? '<b>' + v + UNIT[k] + '</b>' : '') +
          '<i style="height:' + Math.round(v / max * 78) + '%"></i><span>' + d.label[i] + '</span></div>';
      }).join('');
    }

    $('#owRange').addEventListener('click', e => {
      const b = e.target.closest('[data-r]');
      if (!b) return;
      $$('#owRange button').forEach(x => x.classList.toggle('is-on', x === b));
      if (b.dataset.r === 'kustom') {
        const v = window.prompt('Rentang tanggal (contoh: 01/11/2026 - 06/11/2026)');
        if (v) { $('#owKustom').textContent = v; toast('Rentang kustom diterapkan'); }
        return;
      }
      $('#owKustom').textContent = 'Pilih Tanggal';
      draw(b.dataset.r);
    });
    draw('hari');
  }

  const tabel = $('#stTabel');
  if (tabel) {
    const cari = $('#stCari'), peran = $('#stPeran');
    const filter = () => {
      const q = cari.value.trim().toLowerCase();
      let n = 0;
      $$('tbody tr', tabel).forEach(tr => {
        const ok = (!q || tr.dataset.cari.includes(q)) && (!peran.value || tr.dataset.peran === peran.value);
        tr.hidden = !ok;
        if (ok) n++;
      });
      $('#stJumlah').textContent = n;
    };
    cari.addEventListener('input', filter);
    peran.addEventListener('change', filter);
  }

  /* ================= Manajemen karyawan (halaman Hak Akses) ================= */
  const apiEl = $('#aksesApi');
  if (apiEl) {
    const API = JSON.parse(apiEl.textContent);
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    const kirim = async (url, body) => {
      const res = await fetch(url, {
        method: 'POST', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(body)
      });
      const d = await res.json().catch(() => ({ ok: false, error: 'Respon server tidak valid' }));
      if (!d.ok) throw new Error(d.error || 'Gagal menyimpan');
      return d;
    };

    /* ================= Manajemen karyawan: aktif (checkbox), peran login, tambah / edit ================= */
    const st = $('#stTabel');
    if (st) {
      const perbaruiAkun = d => {
        if (d.akun) $('#stAkun').textContent = d.akun;
        if (d.akunKet) $('#stAkunKet').textContent = d.akunKet;
      };

      st.addEventListener('change', async e => {
        const tr = e.target.closest('tr[data-uid]');
        if (!tr) return;

        /* centang aktif / nonaktif */
        const cb = e.target.closest('input[data-aktif]');
        if (cb) {
          const want = cb.checked;
          if (!want && !window.confirm('Nonaktifkan akun ' + tr.dataset.nama + '? Ia akan langsung keluar dan tidak bisa masuk lagi.')) {
            cb.checked = true;
            return;
          }
          cb.disabled = true;
          try {
            const d = await kirim(API.aktif, { user_id: +tr.dataset.uid, aktif: want });
            tr.querySelector('.ow-av').classList.toggle('is-off', !want);
            perbaruiAkun(d);
            toast(want ? 'Akun ' + tr.dataset.nama + ' diaktifkan' : 'Akun ' + tr.dataset.nama + ' dinonaktifkan');
          } catch (err) { cb.checked = !want; toast(err.message); }
          cb.disabled = false;
          return;
        }

        /* ganti peran login */
        const sel = e.target.closest('select[data-peran-sel]');
        if (sel) {
          const lama = tr.dataset.role;
          sel.disabled = true;
          try {
            await kirim(API.setPeran, { user_id: +tr.dataset.uid, role: sel.value });
            toast('Peran ' + tr.dataset.nama + ' diubah. Memuat ulang...');
            setTimeout(() => location.reload(), 600);
          } catch (err) { sel.value = lama; toast(err.message); sel.disabled = false; }
        }
      });

      /* dialog tambah / edit */
      const dlg = $('#stDialog'), form = $('#stForm'), errEl = $('#stErr');
      const buka = tr => {
        const baru = !tr;
        $('#stDlgJudul').textContent = baru ? 'Tambah Karyawan' : 'Edit Karyawan';
        $('#stId').value = baru ? '' : tr.dataset.uid;
        $('#stNama').value = baru ? '' : tr.dataset.nama;
        $('#stUser').value = '';
        $('#stUserWrap').hidden = !baru;
        $('#stRole').value = baru ? 'kasir' : tr.dataset.role;
        $('#stPass').value = '';
        $('#stPass').required = baru;
        $('#stPassLabel').textContent = baru ? 'Kata sandi' : 'Kata sandi baru (kosongkan bila tidak diganti)';
        errEl.hidden = true;
        dlg.showModal();
        $('#stNama').focus();
      };
      $('#btnTambah').addEventListener('click', () => buka(null));
      st.addEventListener('click', e => {
        const b = e.target.closest('[data-edit]');
        if (b) buka(b.closest('tr'));
      });
      $('#stBatal').addEventListener('click', () => dlg.close());
      form.addEventListener('submit', async e => {
        e.preventDefault();
        const id = +$('#stId').value, simpan = $('#stSimpan');
        simpan.disabled = true;
        errEl.hidden = true;
        try {
          if (id) {
            await kirim(API.ubah, { user_id: id, nama: $('#stNama').value, role: $('#stRole').value, password: $('#stPass').value });
          } else {
            await kirim(API.tambah, { nama: $('#stNama').value, username: $('#stUser').value, role: $('#stRole').value, password: $('#stPass').value });
          }
          dlg.close();
          toast('Data karyawan tersimpan. Memuat ulang...');
          setTimeout(() => location.reload(), 600);
        } catch (err) { errEl.textContent = err.message; errEl.hidden = false; }
        simpan.disabled = false;
      });
    }
  }
})();
