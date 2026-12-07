/* Halaman login: tampilkan/sembunyikan kata sandi, isi akun contoh (mode dev), ringkas papan menu di layar sempit */
(function () {
  const pass = document.getElementById('lgPass');
  const user = document.getElementById('lgUser');
  const btn  = document.getElementById('lgToggle');

  if (btn && pass) {
    btn.addEventListener('click', function () {
      const show = pass.type === 'password';
      pass.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Sembunyikan' : 'Tampilkan';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  }

  document.querySelectorAll('.lg-dev [data-u]').forEach(function (b) {
    b.addEventListener('click', function () {
      user.value = b.dataset.u;
      pass.value = b.dataset.p;
      pass.focus();
    });
  });

  const dir = document.querySelector('.lg-dir');
  if (dir && window.matchMedia('(max-width: 899px)').matches) {
    dir.open = false;
  }
})();
