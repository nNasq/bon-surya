(function () {
  const box = document.getElementById('qrisTrack');
  if (!box) return;
  let jalan = false;
  async function segarkan() {
    if (jalan || document.hidden) return;
    jalan = true;
    try {
      const r = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } });
      const d = await r.json();
      if (d.ok && typeof d.html === 'string') box.innerHTML = d.html;
    } catch (e) { /* koneksi putus sesaat: coba lagi putaran berikutnya */ }
    jalan = false;
  }
  setInterval(segarkan, 5000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) segarkan(); });
})();
