/* Tombol "Pulihkan" di bagian Arsip (menu, voucher, banner, grup & pilihan varian). */
(function () {
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  document.addEventListener('click', async e => {
    const btn = e.target.closest('.arsip__btn');
    if (!btn) return;

    const box = btn.closest('.arsip');
    const err = box.querySelector('.arsip__err');
    const nama = (btn.closest('li').querySelector('b') || {}).textContent || 'data ini';
    if (!window.confirm('Pulihkan "' + nama + '" dari arsip?')) return;

    err.hidden = true;
    btn.disabled = true;
    try {
      const res = await fetch(btn.dataset.arsipUrl, {
        method: 'POST', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ id: Number(btn.dataset.arsipId) })
      });
      const d = await res.json().catch(() => ({ ok: false, error: 'Respon server tidak valid' }));
      if (!d.ok) throw new Error(d.error || 'Gagal memulihkan');
      location.reload();
    } catch (ex) {
      err.textContent = ex.message;
      err.hidden = false;
      btn.disabled = false;
    }
  });
})();
