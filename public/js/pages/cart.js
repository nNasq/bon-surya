(function () {
  window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const list = document.getElementById('cartList');

  if (list) {
    list.addEventListener('click', async e => {
      const b = e.target.closest('[data-act]'); if (!b || b.disabled) return;
      const card = b.closest('.cart-item');
      b.disabled = true;
      try {
        const res = await fetch(API_CART, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ action: 'remove', line: card.dataset.line })
        });
        const d = await res.json();
        if (!d.ok) throw new Error(d.error || 'Gagal');
        location.reload();
        return;
      } catch (err) {
        toast('Porsi gagal dihapus: ' + err.message);
      }
      b.disabled = false;
    });
  }

  const pay = document.getElementById('payBtn');
  if (pay) {
    document.getElementById('methods').addEventListener('change', e => {
      pay.href = e.target.value === 'qris' ? APP.routes.payment : e.target.value === 'tunai' ? APP.routes.paymentTunai : e.target.value === 'kartu' ? APP.routes.paymentDebit : APP.routes.statusPaid + '?metode=' + e.target.value + '&csrf=' + encodeURIComponent(csrf);
    });
  }

  /* ---------- Kartu loyalty (halaman checkout) ---------- */
  const lBox = document.getElementById('loyaltyBox');
  if (lBox) {
    const $ = id => document.getElementById(id);
    const input = $('loyaltyCode'), btn = $('btnLoyalty'), msg = $('loyaltyMsg');
    const showMsg = t => { msg.textContent = t || ''; msg.hidden = !t; };

    async function kirim(payload) {
      const res = await fetch(APP.routes.loyalty, {
        method: 'POST', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      let d = {};
      try { d = await res.json(); } catch (e) { /* abaikan */ }
      if (!res.ok || !d.ok) throw new Error(d.error || 'Gagal memproses kartu loyalty');
      return d;
    }

    async function pakai() {
      const kode = input.value.trim();
      if (!kode) { showMsg('Isi kode kartu dulu'); input.focus(); return; }
      btn.disabled = true; showMsg('');
      try { await kirim({ action: 'apply', kode }); location.reload(); }
      catch (err) { showMsg(err.message); btn.disabled = false; }
    }

    btn.addEventListener('click', pakai);
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); pakai(); } });
    input.addEventListener('input', () => { input.value = input.value.toUpperCase().replace(/[^A-Z0-9-]/g, ''); showMsg(''); });
    $('btnLoyaltyDel').addEventListener('click', async e => {
      const b = e.currentTarget;
      b.disabled = true;
      try { await kirim({ action: 'remove' }); location.reload(); }
      catch (err) { showMsg(err.message); b.disabled = false; }
    });
  }

  /* ---------- Kode voucher (halaman checkout) ---------- */
  const vBox = document.getElementById('voucherBox');
  if (vBox) {
    const $ = id => document.getElementById(id);
    const input = $('promoCode'), btn = $('btnPromo'), msg = $('voucherMsg');

    const showMsg = t => { msg.textContent = t || ''; msg.hidden = !t; };

    /* Semua angka (diskon, PB1, pembulatan, total) dihitung server: cukup muat ulang halaman */
    const render = () => location.reload();

    async function kirim(payload) {
      const res = await fetch(APP.routes.voucher, {
        method: 'POST', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      });
      let d = {};
      try { d = await res.json(); } catch (e) { /* abaikan */ }
      if (!res.ok || !d.ok) throw new Error(d.error || 'Gagal memproses voucher');
      return d;
    }

    async function pakai() {
      const kode = input.value.trim();
      if (!kode) { showMsg('Isi kode voucher dulu'); input.focus(); return; }
      btn.disabled = true; showMsg('');
      try { render(await kirim({ action: 'apply', kode })); }
      catch (err) { showMsg(err.message); btn.disabled = false; }
    }

    btn.addEventListener('click', pakai);
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); pakai(); } });
    input.addEventListener('input', () => { input.value = input.value.toUpperCase().replace(/[^A-Z0-9_-]/g, ''); showMsg(''); });
    $('btnVoucherDel').addEventListener('click', async e => {
      const b = e.currentTarget;
      b.disabled = true;
      try { render(await kirim({ action: 'remove' })); }
      catch (err) { showMsg(err.message); b.disabled = false; }
    });
  }
})();
