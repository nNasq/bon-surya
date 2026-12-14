(function () {
  const grid = document.getElementById('qrGrid');
  if (!grid || !window.QR) return;
  const baseInput = document.getElementById('qrBase'), hint = document.getElementById('qrBaseHint');
  const KEY = 'bonSuryaQrBase';
  const hintAwal = hint.textContent;
  const toast = m => window.toast && window.toast(m);

  const rapikan = v => String(v || '').trim().replace(/\/+$/, '');
  let saved = '';
  try { saved = localStorage.getItem(KEY) || ''; } catch (e) { /* penyimpanan dimatikan */ }
  baseInput.value = saved;

  /* Alamat penuh yang ditanam di QR = alamat situs (isian / alamat halaman ini) + jalur /scan/qr/KODE */
  function alamat(card) {
    const u = new URL(card.dataset.url, location.href);
    const base = rapikan(baseInput.value);
    if (!base) return u.href;
    const b = new URL(base);
    return b.origin + (b.pathname.replace(/\/+$/, '')) + u.pathname.replace(/^.*?(\/scan\/qr\/)/, '$1');
  }
  const lokal = a => /^(localhost|127\.|0\.0\.0\.0|\[::1\])/.test(new URL(a).hostname);

  function render() {
    const bad = baseInput.value.trim() !== '' && !/^https?:\/\/[^\s]+$/i.test(baseInput.value.trim());
    hint.classList.toggle('is-warn', bad);
    if (bad) { hint.textContent = 'Alamat harus diawali http:// atau https://'; return; }
    grid.querySelectorAll('.qr-card').forEach(card => {
      card.querySelector('.qr-img').innerHTML = QR.svg(alamat(card), { border: 2, dark: '#000', light: '#fff' });
    });
    const sample = grid.querySelector('.qr-card');
    if (sample && lokal(alamat(sample))) {
      hint.classList.add('is-warn');
      hint.textContent = 'QR masih memakai alamat lokal (localhost) sehingga tidak bisa dibuka dari HP pelanggan. Isi alamat situs yang sebenarnya.';
    } else { hint.classList.remove('is-warn'); hint.textContent = hintAwal; }
  }

  baseInput.addEventListener('input', () => {
    try { localStorage.setItem(KEY, rapikan(baseInput.value)); } catch (e) { /* abaikan */ }
    render();
  });

  function cetak(card) {
    document.body.removeAttribute('data-print-one');
    grid.querySelectorAll('.is-print').forEach(c => c.classList.remove('is-print'));
    if (card) { card.classList.add('is-print'); document.body.setAttribute('data-print-one', '1'); }
    const bersih = () => { document.body.removeAttribute('data-print-one'); grid.querySelectorAll('.is-print').forEach(c => c.classList.remove('is-print')); };
    window.addEventListener('afterprint', bersih, { once: true });
    window.print();
  }

  /* Unduh PNG: QR + nomor meja + kode unik */
  function unduh(card) {
    const W = 1000, H = 1240, pad = 90;
    const svg = QR.svg(alamat(card), { border: 1, dark: '#000', light: '#fff' });
    const img = new Image();
    img.onload = () => {
      const c = document.createElement('canvas'); c.width = W; c.height = H;
      const g = c.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, W, H);
      g.imageSmoothingEnabled = false;
      g.drawImage(img, pad, pad, W - pad * 2, W - pad * 2);
      g.fillStyle = '#000'; g.textAlign = 'center';
      g.font = '700 84px sans-serif'; g.fillText('Meja ' + card.dataset.no, W / 2, W - pad + 110);
      g.font = '800 70px monospace'; g.fillText(card.dataset.kode, W / 2, W - pad + 205);
      g.font = '500 38px sans-serif'; g.fillText('Scan untuk memesan', W / 2, W - pad + 270);
      c.toBlob(b => {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(b); a.download = 'qr-meja-' + card.dataset.no + '.png';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
      }, 'image/png');
    };
    img.onerror = () => toast('Gagal membuat gambar QR');
    img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
  }

  grid.addEventListener('click', e => {
    const b = e.target.closest('[data-act]'); if (!b) return;
    const card = b.closest('.qr-card');
    if (b.dataset.act === 'print') cetak(card); else unduh(card);
  });
  document.getElementById('qrAll').addEventListener('click', () => cetak(null));

  /* Tambah meja baru */
  const dlgEl = document.getElementById('dlgMeja');
  if (dlgEl && window.bootstrap) {
    const dlg = bootstrap.Modal.getOrCreateInstance(dlgEl);
    const frm = document.getElementById('frmMeja'), err = document.getElementById('mejaErr'), save = document.getElementById('mejaSave');
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    document.getElementById('mejaAdd').addEventListener('click', () => {
      frm.reset(); err.hidden = true; dlg.show();
    });
    dlgEl.addEventListener('shown.bs.modal', () => document.getElementById('mNo').focus());
    frm.addEventListener('submit', async e => {
      e.preventDefault();
      save.disabled = true; err.hidden = true;
      try {
        const res = await fetch(window.MEJA_API, {
          method: 'POST', cache: 'no-store',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ no: document.getElementById('mNo').value, area: document.getElementById('mArea').value, kursi: +document.getElementById('mKursi').value })
        });
        const d = await res.json().catch(() => ({ ok: false, error: 'Respon server tidak valid' }));
        if (!d.ok) throw new Error(d.error || 'Gagal menyimpan');
        dlg.hide(); toast('Meja ditambahkan. Memuat ulang...');
        setTimeout(() => location.reload(), 500);
      } catch (ex) { err.textContent = ex.message; err.hidden = false; }
      save.disabled = false;
    });
  }

  render();
})();
