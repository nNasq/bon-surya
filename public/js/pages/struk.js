(function () {
  const btn = document.getElementById('btnCetak');
  if (btn) btn.addEventListener('click', () => window.print());

  /* Salin password WiFi */
  const cp = document.getElementById('btnWifi');
  if (cp) cp.addEventListener('click', async () => {
    const teks = cp.dataset.copy;
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(teks);
      } else {
        const ta = document.createElement('textarea');
        ta.value = teks; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
      }
      cp.classList.add('ok'); cp.textContent = 'Tersalin';
      setTimeout(() => { cp.classList.remove('ok'); cp.textContent = 'Salin'; }, 1800);
    } catch (err) { toast('Password WiFi: ' + teks); }
  });
})();
