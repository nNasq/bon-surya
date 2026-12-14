/* Auto-refresh untuk layar Dapur, Pelayan, dan Kasir.
 *   Live.start({ run: async (signal) => {...}, every: 3000, skip: () => bool })
 * - run() mengambil data terbaru & menggambar ulang; bila melempar galat dianggap gagal.
 * - Tidak pernah dua permintaan sekaligus; permintaan yang menggantung dibatalkan setelah 8 detik.
 * - Segera menyegarkan saat tab dibuka kembali, jendela difokuskan, atau internet kembali.
 * - Tab di latar belakang tetap menyegarkan (lebih jarang) supaya bunyi pesanan baru tidak terlewat.
 * - Lencana kecil di pojok kiri bawah menunjukkan status: Live / Terputus. */
(function () {
  const jam = () => new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });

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
    } catch (e) { /* audio diblokir sebelum ada interaksi */ }
  }

  function lencana() {
    const el = document.createElement('div');
    el.setAttribute('role', 'status');
    el.style.cssText = 'position:fixed;left:12px;bottom:12px;z-index:1080;display:flex;align-items:center;gap:7px;padding:6px 12px;border-radius:999px;' +
      'background:rgba(20,20,20,.82);color:#fff;font:600 12px/1 system-ui,sans-serif;box-shadow:0 2px 10px rgba(0,0,0,.25);pointer-events:none';
    el.innerHTML = '<i style="width:8px;height:8px;border-radius:50%;background:#9ca3af"></i><span>Menyambung…</span>';
    document.body.appendChild(el);
    return (ok, teks) => {
      el.firstChild.style.background = ok ? '#22c55e' : '#ef4444';
      el.lastChild.textContent = teks;
    };
  }

  function start(opt) {
    const every = opt.every || 3000, slow = opt.slow || 15000, skip = opt.skip || (() => false);
    const tampil = lencana();
    let jalan = false, gagal = 0, timer = null;

    async function putaran() {
      if (jalan || skip()) return;
      jalan = true;
      const ac = new AbortController(), t = setTimeout(() => ac.abort(), 8000);
      try {
        await opt.run(ac.signal);
        gagal = 0;
        tampil(true, 'Live · ' + jam());
      } catch (e) {
        gagal++;
        if (gagal >= 2) tampil(false, 'Terputus · mencoba lagi…');
      }
      clearTimeout(t);
      jalan = false;
    }
    function jadwal() {
      clearTimeout(timer);
      timer = setTimeout(async () => { await putaran(); jadwal(); }, document.hidden ? slow : every);
    }
    const segera = () => { putaran(); jadwal(); };
    document.addEventListener('visibilitychange', () => { if (!document.hidden) segera(); });
    window.addEventListener('focus', segera);
    window.addEventListener('online', segera);
    window.addEventListener('offline', () => tampil(false, 'Offline'));
    tampil(true, 'Live · ' + jam());
    jadwal();
    return { sekarang: segera };
  }

  window.Live = { start, beep };
})();
