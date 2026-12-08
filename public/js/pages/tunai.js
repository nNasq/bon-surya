(function () {
  const root = document.querySelector('.app--tunai');
  const meja = root.dataset.meja;

  /* Salin kode pesanan supaya mudah disebutkan / ditunjukkan ke kasir */
  const btnCopy = document.getElementById('btnCopy');
  btnCopy.addEventListener('click', async () => {
    const kode = root.dataset.ref;
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(kode);
      } else {
        const ta = document.createElement('textarea');
        ta.value = kode; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
      }
      btnCopy.classList.add('ok');
      btnCopy.querySelector('span').textContent = 'Tersalin';
      setTimeout(() => { btnCopy.classList.remove('ok'); btnCopy.querySelector('span').textContent = 'Salin'; }, 1800);
    } catch (err) { toast('Kode pesanan: ' + kode); }
  });

  /* Panggil pelayan (alasan: cash_payment) bila pelanggan tidak bisa ke kasir (hanya ada di halaman Bayar Tunai) */
  const btnCall = document.getElementById('btnCall');
  if (btnCall) btnCall.addEventListener('click', async e => {
    e.preventDefault();
    try {
      const res = await fetch(APP.routes.panggil, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ reason: 'cash_payment' })
      });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal');
      toast(d.dup ? 'Panggilan Anda sudah diterima, mohon tunggu sebentar.' : 'Pelayan dipanggil ke Meja ' + meja + '.');
    } catch (err) { toast('Gagal memanggil pelayan: ' + err.message); }
  });

  /* Pantau pembayaran: begitu kasir menandai lunas, otomatis lanjut ke Status Pesanan */
  const state = document.getElementById('tnState');
  const stateText = document.getElementById('tnStateText');
  let selesai = false;
  async function cek() {
    if (selesai) return;
    try {
      const res = await fetch(root.dataset.cek, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
      const d = await res.json();
      if (d.ok && d.bayar === 'paid') {
        selesai = true;
        state.classList.add('is-paid');
        stateText.textContent = 'Pembayaran diterima. Mengalihkan…';
        toast('Pembayaran ' + (root.dataset.label || 'tunai') + ' sudah dikonfirmasi. Terima kasih!');
        setTimeout(() => { location.href = root.dataset.lanjut; }, 1400);
      }
    } catch (err) { /* koneksi terputus sesaat: coba lagi pada putaran berikutnya */ }
  }
  setInterval(cek, 4000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) cek(); });
  cek();
})();
