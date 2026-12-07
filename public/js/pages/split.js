/* Split bill = kalkulator pembagian saja. Tidak ada pembayaran, QRIS, atau status lunas per orang. */
(function () {
  const S = window.SPLIT;
  const $ = id => document.getElementById(id);
  const rp = n => 'Rp ' + n.toLocaleString('id-ID');
  const MAX = 10;
  const meja = document.querySelector('.app--pay').dataset.meja;
  let n = S.n, mode = 'rata';
  let assign = S.lines.map((_, i) => i % n);

  function amounts() {
    if (mode === 'rata') { const sh = Math.ceil(S.total / n / 100) * 100; return Array(n).fill(sh); }
    const a = Array(n).fill(0);
    S.lines.forEach((l, i) => { a[Math.min(assign[i], n - 1)] += l.sum; });
    return a.map(v => Math.round(v * (1 + S.pajak)));
  }

  function render() {
    const a = amounts();
    $('cnt').textContent = n; $('cnt2').textContent = n;
    ['nMinus', 'nMinus2'].forEach(id => $(id).disabled = n <= 2);
    ['nPlus', 'nPlus2'].forEach(id => $(id).disabled = n >= MAX);
    $('share').textContent = rp(a[0]);
    $('pass').textContent = a[0] * n === S.total ? 'Tepat & Bersih' : 'Dibulatkan ke atas';

    $('assign').innerHTML = S.lines.map((l, i) =>
      '<li><span><b>' + l.n + '</b>' + rp(l.sum) + '</span><select data-i="' + i + '" aria-label="Ditanggung oleh">' +
      a.map((_, p) => '<option value="' + p + '"' + (Math.min(assign[i], n - 1) === p ? ' selected' : '') + '>Orang ' + (p + 1) + '</option>').join('') +
      '</select></li>').join('');

    const jml = Array(n).fill(0);
    S.lines.forEach((_, i) => { jml[Math.min(assign[i], n - 1)]++; });
    $('people').innerHTML = a.map((v, p) =>
      '<li><span class="av">' + String.fromCharCode(65 + p) + '</span>' +
      '<div class="p-t"><b>Orang ' + (p + 1) + '</b><small>' + (mode === 'item' ? jml[p] + ' menu' : 'Bagian sama rata') + '</small></div>' +
      '<strong class="p-amt">' + rp(v) + '</strong></li>').join('');

    $('partCount').textContent = n + ' Orang • total ' + rp(a.reduce((x, y) => x + y, 0));
  }

  function ubah(d) { n = Math.max(2, Math.min(MAX, n + d)); render(); }
  ['nMinus', 'nMinus2'].forEach(id => $(id).addEventListener('click', () => ubah(-1)));
  ['nPlus', 'nPlus2'].forEach(id => $(id).addEventListener('click', () => ubah(1)));
  $('assign').addEventListener('change', e => { assign[+e.target.dataset.i] = +e.target.value; render(); });
  document.querySelectorAll('.tabs button').forEach(b => b.addEventListener('click', () => {
    mode = b.dataset.mode;
    document.querySelectorAll('.tabs button').forEach(x => x.classList.toggle('is-active', x === b));
    $('paneRata').hidden = mode !== 'rata'; $('paneItem').hidden = mode !== 'item';
    render();
  }));

  /* Bagikan hasil hitungan sebagai teks biasa (bukan tautan bayar) */
  function teks() {
    return 'Hitungan patungan Meja ' + meja + '\nTotal tagihan: ' + rp(S.total) + '\n\n' +
      amounts().map((v, p) => 'Orang ' + (p + 1) + ': ' + rp(v)).join('\n') +
      '\n\nHanya hitungan. Pembayaran ke restoran tetap 1 tagihan untuk satu meja.';
  }
  const share = $('btnShare');
  share.addEventListener('click', () => {
    const t = teks();
    if (navigator.share) navigator.share({ text: t }).catch(() => {});
    else window.open('https://wa.me/?text=' + encodeURIComponent(t), '_blank', 'noopener');
  });
  share.addEventListener('keydown', e => { if (e.key === 'Enter') share.click(); });
  render();
})();
