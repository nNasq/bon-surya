(function () {
  const root = document.querySelector('.app--pay');
  const batas = +root.dataset.batas;
  const akhir = Date.now() + (+root.dataset.sisa) * 1000;   // sisa waktu dari server
  const meja = root.dataset.meja;

  const clock = document.getElementById('clock');
  const bar = document.getElementById('timerBar');
  let t;

  /* Waktu habis: pindah ke halaman Pembayaran Gagal (sesi, meja, dan keranjang tetap tersimpan) */
  function habis() { location.replace(root.dataset.gagal); }
  function tick() {
    const sisa = Math.max(0, Math.ceil((akhir - Date.now()) / 1000));
    const m = String(Math.floor(sisa / 60)).padStart(2, '0');
    const s = String(sisa % 60).padStart(2, '0');
    clock.textContent = m + ':' + s;
    bar.style.width = (sisa / batas * 100) + '%';
    if (sisa <= 0) { clearInterval(t); habis(); }
  }
  tick();
  t = setInterval(tick, 1000);

  /* Tanya server tiap 3 detik apakah QRIS sudah dibayar (server membaca status dari Midtrans) */
  const cek = setInterval(async () => {
    try {
      const r = await fetch(root.dataset.cek, { headers: { Accept: 'application/json' } });
      const d = await r.json();
      if (d.lunas) { clearInterval(cek); clearInterval(t); location.replace(d.next); }
    } catch (e) { /* gangguan sesaat: coba lagi 3 detik kemudian */ }
  }, 3000);

  /* Sandbox: satu klik = bayar lewat simulator Midtrans (server-side), lalu langsung ke live tracking pesanan */
  const btnSim = document.getElementById('btnSim');
  if (btnSim) {
    const label = btnSim.textContent;
    btnSim.addEventListener('click', async () => {
      btnSim.disabled = true;
      btnSim.textContent = 'Memproses pembayaran…';
      try {
        const res = await fetch(btnSim.dataset.url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
          body: '{}'
        });
        const d = await res.json();
        if (!d.ok) throw new Error(d.error || 'Gagal');
        clearInterval(cek); clearInterval(t);
        btnSim.textContent = 'Pembayaran berhasil ✓';
        location.replace(d.next);
      } catch (err) {
        toast('Simulasi gagal: ' + err.message, 6000);
        btnSim.disabled = false;
        btnSim.textContent = label;
      }
    });
  }

  document.getElementById('btnCall').addEventListener('click', async e => {
    e.preventDefault();
    try {
      const res = await fetch(APP.routes.panggil, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ reason: 'cash_payment' })
      });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal');
      toast('Pelayan dipanggil ke Meja ' + meja + '.');
    } catch (err) { toast('Gagal memanggil pelayan: ' + err.message); }
  });
})();
