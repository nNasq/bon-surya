(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const call = document.getElementById('btnCall');
  const struk = document.getElementById('btnStruk');
  const steps = document.getElementById('steps');

  if (call) call.addEventListener('click', async () => {
    call.disabled = true;
    try {
      const res = await fetch(APP.routes.panggil, {
        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ reason: 'help' })
      });
      const d = await res.json();
      if (!d.ok) throw new Error(d.error || 'Gagal');
      toast(d.dup ? 'Pelayan sudah dipanggil, mohon tunggu sebentar.' : 'Pelayan telah dipanggil ke meja Anda.');
    } catch (err) { toast('Gagal memanggil pelayan: ' + err.message); }
    call.disabled = false;
  });
  if (struk) struk.addEventListener('click', () => {
    if (struk.dataset.lunas === '1') location.href = struk.dataset.url;
    else toast('Struk digital tersedia setelah pesanan dibayar lunas di kasir');
  });

  /* Tahap pesanan dibaca dari server tiap 8 detik; muat ulang halaman bila berubah */
  if (steps) {
    const stage = +steps.dataset.stage;
    const bayar = document.querySelector('.grand-l') ? document.querySelector('.grand-l').textContent : '';
    setInterval(async () => {
      if (document.hidden) return;
      try {
        const d = await (await fetch(APP.routes.progres, { cache: 'no-store' })).json();
        if (d.ok && (d.stage !== stage || (d.bayar === 'paid') !== /Lunas/.test(bayar))) location.reload();
      } catch (e) { /* coba lagi */ }
    }, 8000);
  }
})();
